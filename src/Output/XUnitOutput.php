<?php

namespace BambooHR\Guardrail\Output;

/**
 * Guardrail.  Copyright (c) 2016-2017, Jonathan Gardiner and BambooHR.
 * Apache 2.0 License
 */

use BambooHR\Guardrail\Config;
use BambooHR\Guardrail\Phases\AnalyzingPhase;
use BambooHR\Guardrail\Util;
use N98\JUnitXml;
use Webmozart\Glob\Glob;

/**
 * Class XUnitOutput
 *
 * @package BambooHR\Guardrail\Output
 */
class XUnitOutput implements OutputInterface {
	/** @var Config  */
	protected $config;

	/** @var JUnitXml\TestSuiteElement[] */
	protected $suites;

	/** @var JUnitXml\Document  */
	protected $doc;

	/**
	 * @var array
	 */
	private $files;

	/** @var array<string, true> Analyzed files to report as passing unless they end up with a failure. */
	private array $analyzedFiles = [];

	/**
	 * @var bool
	 */
	protected $emitErrors;

	/**
	 * @var mixed
	 */
	private $emitList = [];

	/**
	 * @var array
	 */
	private $counts = [];

	protected int $totalErrors = 0;
	protected int $displayedErrors = 0;

	/**
	 * @var array
	 */
	protected $silenced = [];

	private $isTTY = false;

	/**
	 * XUnitOutput constructor.
	 *
	 * @param Config $config Instance of Config
	 * @guardrail-ignore Standard.Unknown.Property
	 */
	public function __construct(Config $config) {
		$this->doc = new JUnitXml\Document();
		$this->doc->formatOutput = true;
		$this->config = $config;
		$this->emitErrors = $config->getOutputLevel() == 1;
		$this->emitList = $config->getEmitList();

		$this->isTTY = posix_isatty(STDOUT);
	}

	public function isTTY(): bool {
		return $this->isTTY;
	}

	/**
	 * getClass
	 *
	 * @param string $className Class name
	 *
	 * @return JUnitXml\TestSuiteElement
	 */
	public function getClass($className) {
		if (!isset($this->suites[$className])) {
			$suite = $this->doc->addTestSuite();
			$suite->setName($className);
			$this->suites[$className] = $suite;
		}
		return $this->suites[$className];
	}

	private function escapeText(string $text): string {
		return str_replace(["&",'"'], ["&nbsp;", "&#34;"], $text);
	}

	/**
	 * incTests
	 *
	 * @return void
	 */
	public function incTests() {
		//$this->suite->addTestCase();
	}

	/**
	 * Records an analyzed file in the diff; it renders as a passing test case unless a failure is reported for it.
	 * Without --diff nothing is recorded, so a full run never emits one passing test case per file in the codebase.
	 *
	 * @param string $fileName The analyzed file
	 *
	 * @return void
	 */
	public function recordAnalyzedFile(string $fileName): void {
		$name = Util::removeInitialPath($this->config->getBasePath(), $fileName);
		$filter = $this->config->getFilter();
		if (!$filter || !$filter->hasFile($name)) {
			return;
		}
		$this->analyzedFiles[$name] = true;
	}

	/**
	 * Adds the passing test cases at render time, so an error reported after a file's ANALYZED message still wins.
	 *
	 * @return void
	 */
	private function addPassedTestCases(): void {
		foreach (array_keys($this->analyzedFiles) as $name) {
			if ($this->hasFailureTestCase($name)) {
				continue;
			}
			$case = $this->getClass(AnalyzingPhase::class)->addTestCase();
			$case->setName($name);
			$case->setClassname(AnalyzingPhase::class);
		}
		$this->analyzedFiles = [];
	}

	/**
	 * @param string $fileName Base-path-relative file name
	 *
	 * @return bool True when any check emitted a failure for the file.
	 */
	private function hasFailureTestCase(string $fileName): bool {
		foreach ($this->files ?? [] as $casesByFile) {
			if (isset($casesByFile[$fileName])) {
				return true;
			}
		}
		return false;
	}

	public function getErrorCounts() {
		return ["total" => $this->totalErrors, "displayed" => $this->displayedErrors];
	}

	/**
	 * getTypeCounts
	 *
	 * @return array
	 */
	public function getTypeCounts() {
		$count = [];
		$failures = $this->doc->getElementsByTagName("failure");
		foreach ($failures as $failure) {
			$type = $failure->getAttribute('type');
			$count[$type] = isset($count[$type]) ? $count[$type] + 1 : 1;
		}
		return $count;
	}

	/**
	 * emitPatternMatches
	 *
	 * @param string $name    The name
	 * @param string $pattern The pattern
	 *
	 * @return bool
	 */
	public static function emitPatternMatches($name, $pattern) {
		if (substr($pattern, -2) == '.*') {
			$start = substr($pattern, 0, -2);
			return (strpos($name, $start) === 0);
		} else {
			return $name == $pattern;
		}
	}

	/**
	 * shouldEmit
	 *
	 * @param string         $fileName   The file name
	 * @param string         $name       The name
	 * @param int            $lineNumber The line number the error occurred on.
	 * @param float|int|null $metric
	 *
	 * @return bool
	 */
	public function shouldEmit($fileName, $name, $lineNumber, float|int|null $metric = null) {
		if (isset($this->silenced[$name]) && $this->silenced[$name] > 0) {
			return false;
		}
		foreach ($this->emitList as $entry) {
			if (
				is_array($entry)
			) {
				if (isset($entry['emit']) && !self::emitPatternMatches($name, $entry['emit'])) {
					continue;
				}
				if (isset($entry['glob']) && !$this->fileMatchesArrayOrString($fileName, $entry['glob'])) {
					continue;
				}
				if (isset($entry['ignore']) && $this->fileMatchesArrayOrString($fileName, $entry['ignore'])) {
					continue;
				}
				if (
					isset($entry['when']) &&
					$entry['when'] == 'new' &&
					(
						!$this->config->getFilter() ||
						!$this->config->getFilter()->shouldEmit($fileName, $name, $lineNumber)
					)
				) {
					continue;
				}
				if (
					isset($entry['when-above']) &&
					!is_null($metric) &&
					$metric <= floatval($entry['when-above'])
				) {
					continue;
				}
				return true;
			} elseif (is_string($entry) && self::emitPatternMatches($name, $entry)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param string $fileName
	 * @param mixed  $haystack
	 *
	 * @return bool
	 */
	private function fileMatchesArrayOrString($fileName, $haystack): bool {
		if (is_array($haystack)) {
			return $this->fileExistsInArray($fileName, $haystack);
		} else {
			return Glob::match("/" . $fileName, "/" . $haystack);
		}
	}

	/**
	 * @param string $fileName
	 * @param array  $entryArray
	 *
	 * @return bool
	 */
	private function fileExistsInArray($fileName, array $entryArray): bool {
		foreach ($entryArray as $entryItem) {
			if (Glob::match("/" . $fileName, "/" . $entryItem)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * silenceType
	 *
	 * @param string $name The name
	 *
	 * @return void
	 */
	public function silenceType($name) {
		if (!isset($this->silenced[$name])) {
			$this->silenced[$name] = 1;
		} else {
			$this->silenced[$name]++;
		}
	}

	/**
	 * resumeType
	 *
	 * @param string $name The name
	 *
	 * @return void
	 */
	public function resumeType($name) {
		$this->silenced[$name]--;
	}

	/**
	 * emitError
	 *
	 * @param string $className  The class name
	 * @param string $fileName   The file name
	 * @param int    $lineNumber The line number
	 * @param string $name       The name
	 * @param string $message    The message
	 *
	 * @return void
	 */
	public function emitError($className, $fileName, $lineNumber, $name, $message = "") {

		++$this->totalErrors;
		if (!$this->shouldEmit($fileName, $name, $lineNumber)) {
			return;
		}
		++$this->displayedErrors;

		$suite = $this->getClass($className);
		if (!isset($this->files[$className][$fileName])) {
			$case = $suite->addTestCase();
			$case->setName($fileName);
			$case->setClassname($className);
			if (!isset($this->files[$className])) {
				$this->files[$className] = [];
			}
			$this->files[$className][$fileName] = $case;
		} else {
			$case = $this->files[$className][$fileName];
		}

		$message .= " on line " . $lineNumber;
		$case->addFailure($this->escapeText($name . ":" . $message), "error");
		if ($this->emitErrors && !$this->isTTY()) {
			echo "E";
		}
		if (!isset($this->counts[$name])) {
			$this->counts[$name] = 1;
		} else {
			++$this->counts[$name];
		}
		$this->outputExtraVerbose("ERROR: $fileName $lineNumber: $name: $message\n");
	}

	public function ttyContent($content): string {
		return $this->isTTY ? $content : "";
	}


	/**
	 * output
	 *
	 * @param string $verbose      The verbose output
	 * @param string $extraVerbose The extra verbose output
	 *
	 * @return void
	 */
	public function output($verbose, $extraVerbose) {
		if ($this->config->getOutputLevel() == 1) {
			echo $verbose;
			flush();
		} elseif ($this->config->getOutputLevel() == 2) {
			echo $extraVerbose . "\n";
			flush();
		}
	}

	/**
	 * getCounts
	 *
	 * @return array
	 */
	public function getCounts() {
		return $this->counts;
	}

	/**
	 * outputVerbose
	 *
	 * @param string $string The output
	 *
	 * @return void
	 */
	public function outputVerbose($string) {
		if ($this->config->getOutputLevel() >= 1) {
			echo $string;
			flush();
		}
	}

	/**
	 * outputExtraVerbose
	 *
	 * @param string $string The output
	 *
	 * @return void
	 */
	public function outputExtraVerbose($string) {
		if ($this->config->getOutputLevel() >= 2) {
			echo $string;
			flush();
		}
	}

	/**
	 * getErrorCount
	 *
	 * @return int
	 */
	public function getErrorCount() {
		$failures = $this->doc->getElementsByTagName("failure");
		return $failures->length;
	}

	/**
	 * renderResults
	 *
	 * @return void
	 */
	public function renderResults() {
		$this->addPassedTestCases();
		if ($this->config->getOutputFile()) {
			$this->doc->save($this->config->getOutputFile());
		} else {
			echo $this->doc->saveXml();
		}
		//print_r($this->getTypeCounts());
	}

	/**
	 * getErrorsByFile
	 *
	 * @return array
	 */
	public function getErrorsByFile() {
		$fileCount = [];
		$failures = $this->doc->getElementsByTagName("failure");
		for ($length = 0; $length < $failures->length; ++$length) {
			$item = $failures->item($length);
			$name = $item->parentNode->attributes->getNamedItem("name")->textContent;
			$fileCount[$name]++;
		}
		return $fileCount;
	}
}
