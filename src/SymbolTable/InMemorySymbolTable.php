<?php

namespace BambooHR\Guardrail\SymbolTable;

/**
 * Guardrail.  Copyright (c) 2016-2017, Jonathan Gardiner and BambooHR.
 * Apache 2.0 License
 */

use PhpParser\Node;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\Interface_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Trait_;

/**
 * Class InMemorySymbolTable
 *
 * @package BambooHR\Guardrail\SymbolTable
 */
class InMemorySymbolTable extends SymbolTable {
	/**
	 * @var array
	 */
	private $classes = [];

	/**
	 * @var array
	 */
	private $functions = [];

	/**
	 * @var array
	 */
	private $interfaces = [];

	/**
	 * @var array
	 */
	private $traits = [];

	/**
	 * @var array
	 */
	private $defines = [];

	/** @var array<string, true> Lowercased names of constants defined in more than one file */
	private array $definesInMultipleFiles = [];

	/**
	 * addFunction
	 *
	 * @param string    $name     The name
	 * @param Function_ $function Instance of FunctionAbstraction
	 * @param string    $file     The file
	 *
	 * @return void
	 */
	public function addFunction($name, Function_ $function, $file) {
		$this->functions[strtolower($name)] = $this->basePath . '/' . $file;
	}

	/**
	 * addClass
	 *
	 * @param string $name  The name
	 * @param Class_ $class Instance of ClassAbstraction
	 * @param string $file  The file
	 *
	 * @return void
	 */
	public function addClass($name, ClassLike $class, $file) {
		$this->classes[strtolower($name)] = $this->basePath . '/' . $file;
	}

	/**
	 * addInterface
	 *
	 * @param string     $name      The name
	 * @param Interface_ $interface Instance of Interface
	 * @param string     $file      The file
	 *
	 * @return void
	 */
	public function addInterface($name, Interface_ $interface, $file) {
		$this->interfaces[strtolower($name)] = $this->basePath . '/' . $file;
	}

	/**
	 * addTrait
	 *
	 * @param string $name  The name
	 * @param Trait_ $trait Instance of Trait_
	 * @param string $file  The file
	 *
	 * @return void
	 */
	public function addTrait($name, Trait_ $trait, $file) {
		$this->traits[strtolower($name)] = $this->basePath . '/' . $file;
	}

	/**
	 * addDefine
	 *
	 * @param string $name   The name
	 * @param Node   $define Instance of Node
	 * @param string $file   The file
	 *
	 * @return void
	 */
	public function addDefine($name, Node $define, $file): void {
		$key = strtolower($name);
		$path = $this->basePath . '/' . $file;
		if (isset($this->defines[$key]) && $this->defines[$key] !== $path) {
			$this->definesInMultipleFiles[$key] = true;
		}
		$this->defines[$key] = $path;
	}

	/**
	 * @param string $name The constant name
	 *
	 * @return bool
	 */
	public function isDefinedInMultipleFiles(string $name): bool {
		return isset($this->definesInMultipleFiles[strtolower($name)]);
	}

	/**
	 * getDefineFile
	 *
	 * @param string $name The name
	 *
	 * @return string
	 */
	public function getDefineFile($name) {
		return isset($this->defines[strtolower($name)]) ? $this->defines[strtolower($name)] : "";
	}

	/**
	 * updateClass
	 *
	 * @param ClassLike $class Instance of ClassLike
	 *
	 * @return void
	 */
	public function updateClass(ClassLike $class) {
		// We don't store the class, so we don't need to update it.
	}


	/**
	 * getTraitFile
	 *
	 * @param string $name The name
	 *
	 * @return mixed
	 */
	public function getTraitFile($name) {
		if (!array_key_exists(strtolower($name), $this->traits)) {
			return null;
		}
		return $this->traits[strtolower($name)];
	}

	/**
	 * getInterfaceFile
	 *
	 * @param string $name The name
	 *
	 * @return mixed
	 */
	public function getInterfaceFile($name) {
		if (!isset($this->interfaces[strtolower($name)])) {
			return "";
		}
		return $this->interfaces[strtolower($name)];
	}

	/**
	 * getClassFile
	 *
	 * @param string $name The name
	 *
	 * @return mixed
	 */
	public function getClassFile($name) {
		if (!isset($this->classes[strtolower($name)])) {
			return "";
		}
		return $this->classes[strtolower($name)];
	}

	/**
	 * getFunctionFile
	 *
	 * @param string $name The name
	 *
	 * @return mixed
	 */
	public function getFunctionFile($name) {
		if (isset($this->functions[strtolower($name)])) {
			return $this->functions[strtolower($name)];
		}
		return "";
	}

	/**
	 * removeFileFromIndex
	 *
	 * @param string $name The name
	 *
	 * @return void
	 */
	public function removeFileFromIndex($name) {
		self::removeFileFromOneIndex($this->traits, $name);
		self::removeFileFromOneIndex($this->interfaces, $name);
		self::removeFileFromOneIndex($this->functions, $name);
		self::removeFileFromOneIndex($this->classes, $name);
	}

	/**
	 * removeFileFromOneIndex
	 *
	 * @param string $index The index
	 * @param string $name  The name
	 *
	 * @return void
	 */
	private static function removeFileFromOneIndex(&$index, $name) {
		foreach ($index as $key => $value) {
			if ($value == $name) {
				unset($index[$key]);
			}
		}
	}

	/**
	 * getClassesThatUseAnyTrait
	 *
	 * @return array
	 */
	public function getClassesThatUseAnyTrait() {
		// grab anything that has a trait
		$return = [];
		foreach ($this->classes as $class) {
			// loop through each class
		}
		return $return;
	}

	/**
	 * isDefinedClass
	 *
	 * More efficient than getAbstractedClass, for the cases where you don't need the class.
	 *
	 * @param string $name The name
	 *
	 * @return bool
	 */
	public function isDefinedClass($name) {
		$class = $this->getAbstractedClass($name);
		if ($class) {
			return true;
		} else {
			return false;
		}
	}

	/**
	 * classExistsAnyNamespace
	 *
	 * @param string $name The class name
	 *
	 * @return bool
	 */
	public function classExistsAnyNamespace($name) {
		return $this->classExistsInNamespace($this->classes, $name);
	}
}
