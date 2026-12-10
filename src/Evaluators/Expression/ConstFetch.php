<?php

namespace BambooHR\Guardrail\Evaluators\Expression;

use BambooHR\Guardrail\Evaluators\ExpressionInterface;
use BambooHR\Guardrail\Scope\ScopeStack;
use BambooHR\Guardrail\SymbolTable\SymbolTable;
use BambooHR\Guardrail\TypeComparer;
use BambooHR\Guardrail\Util;
use PhpParser\ConstExprEvaluationException;
use PhpParser\ConstExprEvaluator;
use PhpParser\Error;
use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

class ConstFetch implements ExpressionInterface
{
	function getInstanceType(): string {
		return Node\Expr\ConstFetch::class;
	}

	function onExit(Node $node, SymbolTable $table, ScopeStack $scopeStack): ?Node {
		/** @var Node\Expr\ConstFetch $constFetch */
		$constFetch = $node;
		return $this->getType($table, $constFetch);
	}

	function getType(SymbolTable $table, Node\Expr\ConstFetch $expr): Node\Identifier {
		return self::typeOfConstExpr($expr, $table) ?? TypeComparer::identifierFromName("mixed");
	}

	/**
	 * PHP type of a constant expression, or null when the value cannot be determined.
	 */
	static function typeOfConstExpr(Node\Expr $expr, SymbolTable $table): ?Node\Identifier {
		$seen = [];
		$evaluator = new ConstExprEvaluator(
			function (Node\Expr $unhandled) use (&$evaluator, &$seen, $table): mixed {
				return self::evaluateConstFetch($unhandled, $table, $evaluator, $seen);
			}
		);
		try {
			// evaluateSilently turns PHP warnings and deprecations into exceptions.
			return self::typeOfValue($evaluator->evaluateSilently($expr));
		} catch (ConstExprEvaluationException) {
			// Keep the type the syntax shows when the value is unknown, e.g. [self::A] or __DIR__.
			if ($expr instanceof Node\Expr\Array_) {
				return TypeComparer::identifierFromName("array");
			}
			if ($expr instanceof Node\Scalar) {
				return Scalar::inferScalar($expr);
			}
			return null;
		}
	}

	private static function typeOfValue(mixed $value): Node\Identifier {
		return TypeComparer::identifierFromName(match (true) {
			is_bool($value) => $value ? "true" : "false",
			is_scalar($value), is_array($value), $value === null => get_debug_type($value),
			// Resources (STDIN) and objects have no declarable type here.
			default => "mixed",
		});
	}

	/**
	 * ConstExprEvaluator fallback. Resolves constants other than true, false and null.
	 *
	 * @param Node\Expr           $expr
	 * @param SymbolTable         $table
	 * @param ConstExprEvaluator  $evaluator
	 * @param array<string, true> $seen      Constants being evaluated, to stop cycles
	 *
	 * @throws ConstExprEvaluationException
	 */
	private static function evaluateConstFetch(Node\Expr $expr, SymbolTable $table, ConstExprEvaluator $evaluator, array &$seen): mixed {
		if (!$expr instanceof Node\Expr\ConstFetch) {
			throw new ConstExprEvaluationException();
		}
		$name = strval($expr->name);
		$namespacedName = strval($expr->name->getAttribute("namespacedName") ?? $name);
		// Unqualified names inside a namespace use the namespaced constant when
		// it exists, and only then fall back to the global constant.
		if (strcasecmp($namespacedName, $name) !== 0 && $table->isDefined($namespacedName)) {
			$name = $namespacedName;
		} elseif (Util::isInternalConstant($name)) {
			return constant($name);
		}

		if ($table->isDefinedInMultipleFiles($name)) {
			throw new ConstExprEvaluationException("Constant $name is defined in more than one file");
		}
		if (isset($seen[$name])) {
			throw new ConstExprEvaluationException("Cyclic constant $name");
		}
		$valueExpr = self::declaredValues($table->getDefineFile($name))[$name] ?? null;
		if ($valueExpr === null) {
			throw new ConstExprEvaluationException("Cannot resolve constant $name");
		}
		$seen[$name] = true;
		try {
			return $evaluator->evaluateDirectly($valueExpr);
		} finally {
			unset($seen[$name]);
		}
	}

	/**
	 * Value expressions of the global constants a file declares, keyed by their
	 * case-sensitive name. A name declared twice maps to null because its value
	 * depends on which declaration runs. Each file is parsed once.
	 *
	 * @return array<string, Node\Expr|null>
	 */
	private static function declaredValues(string $file): array {
		static $valuesByFile = [];
		return $valuesByFile[$file] ??= self::parseDeclaredValues($file);
	}

	/**
	 * @return array<string, Node\Expr|null>
	 */
	private static function parseDeclaredValues(string $file): array {
		$contents = is_file($file) ? file_get_contents($file) : false;
		if ($contents === false) {
			return [];
		}
		try {
			$stmts = (new ParserFactory())->create(ParserFactory::PREFER_PHP7)->parse($contents) ?? [];
		} catch (Error) {
			return [];
		}
		$traverser = new NodeTraverser();
		$traverser->addVisitor(new NameResolver());
		$stmts = $traverser->traverse($stmts);

		$values = [];
		$declarations = (new NodeFinder())->find($stmts, fn(Node $node) => $node instanceof Node\Stmt\Const_ || self::isDefineCall($node));
		foreach ($declarations as $declaration) {
			if ($declaration instanceof Node\Stmt\Const_) {
				foreach ($declaration->consts as $const) {
					$name = strval($const->namespacedName);
					$values[$name] = array_key_exists($name, $values) ? null : $const->value;
				}
			} else {
				/** @var Node\Expr\FuncCall $declaration */
				$name = $declaration->args[0]->value->value;
				$values[$name] = array_key_exists($name, $values) ? null : $declaration->args[1]->value;
			}
		}
		return $values;
	}

	private static function isDefineCall(Node $node): bool {
		return $node instanceof Node\Expr\FuncCall &&
			$node->name instanceof Node\Name &&
			strcasecmp($node->name->toString(), "define") === 0 &&
			isset($node->args[0], $node->args[1]) &&
			$node->args[0] instanceof Node\Arg &&
			$node->args[1] instanceof Node\Arg &&
			$node->args[0]->value instanceof Node\Scalar\String_;
	}
}
