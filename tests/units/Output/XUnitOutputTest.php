<?php

declare(strict_types=1);

namespace BambooHR\Guardrail\Tests\units\Output;

use BambooHR\Guardrail\Filters\UnifiedDiffFilter;
use BambooHR\Guardrail\Output\XUnitOutput;
use BambooHR\Guardrail\Tests\TestConfig;
use PHPUnit\Framework\TestCase;

class XUnitOutputTest extends TestCase {

	/**
	 * @dataProvider shouldEmitIgnoreProvider
	 */
	public function testShouldEmitIgnoreArray($fileName, $expected) : void {
		$emitList = [
			[
				'ignore' => ['**/app/BambooHR/Controller/TimeOff/**/*', '**/app/BambooHR/Silo/Benefits/Shared/**/*'],
			]
		];
		$config = new TestConfig('', $emitList);
		$output = new XUnitOutput($config);
		$actual = $output->shouldEmit($fileName, '', 0);
		self::assertEquals($expected, $actual);
	}

	public static function shouldEmitIgnoreProvider() {
		return [
			['app/BambooHR/Silo/Benefits/Shared/BenefitCalculator/Settings/GroupPlanCalculatorSetting/RateSplittableGroupPlanCalculatorSetting.php', false],
			['app/BambooHR/Controller/SomeTestOne.php', true]
		];
	}

	/**
	 * @dataProvider shouldEmitGlobProvider
	 */
	public function testShouldEmitGlobArray($fileName, $expected) : void {
		$emitList = [
			[
				'glob' => ['**/app/BambooHR/Silo/Benefits/Shared/**/*'],
			]
		];
		$config = new TestConfig('', $emitList);
		$output = new XUnitOutput($config);
		$actual = $output->shouldEmit($fileName, '', 0);
		self::assertEquals($expected, $actual);
	}

	public static function shouldEmitGlobProvider() {
		return [
			['app/BambooHR/Silo/Benefits/Shared/BenefitCalculator/Settings/GroupPlanCalculatorSetting/RateSplittableGroupPlanCalculatorSetting.php', true],
			['app/BambooHR/Controller/SomeTestOne.php', false]
		];
	}

	public function testIncTests() : void {
		$config = new TestConfig('', []);
		$output = new XUnitOutput($config);

		$errorCountBefore = $output->getErrorCount();
		$countsBefore = $output->getCounts();

		$output->incTests();

		$errorCountAfter = $output->getErrorCount();
		$countsAfter = $output->getCounts();

		self::assertEquals($errorCountBefore, $errorCountAfter, 'incTests should not change error count');
		self::assertEquals($countsBefore, $countsAfter, 'incTests should not change counts');
	}

	public function testRecordAnalyzedFileAddsPassingTestCaseForDiffFile() : void {
		$output = $this->makeDiffOutput([], ['app/Clean.php']);

		$output->recordAnalyzedFile('/base/app/Clean.php');

		self::assertSame(['app/Clean.php' => 0], $this->renderTestCases($output));
		self::assertSame(0, $output->getErrorCount());
	}

	public function testRecordAnalyzedFileWithoutDiffAddsNothing() : void {
		$output = new XUnitOutput(new TestConfig('', [], ['basePath' => '/base/']));

		$output->recordAnalyzedFile('/base/app/Clean.php');

		self::assertSame([], $this->renderTestCases($output));
	}

	public function testRecordAnalyzedFileSkipsFilesOutsideTheDiff() : void {
		$output = $this->makeDiffOutput([], ['app/Changed.php']);

		$output->recordAnalyzedFile('/base/app/Changed.php');
		$output->recordAnalyzedFile('/base/app/Untouched.php');

		self::assertSame(['app/Changed.php' => 0], $this->renderTestCases($output));
	}

	public function testRecordAnalyzedFileMatchesFileListPathsWithoutBasePath() : void {
		$output = $this->makeDiffOutput([], ['app/Listed.php']);

		$output->recordAnalyzedFile('app/Listed.php');

		self::assertSame(['app/Listed.php' => 0], $this->renderTestCases($output));
	}

	public function testRecordAnalyzedFileSkipsFileWithFailures() : void {
		$output = $this->makeDiffOutput(['Test.Error'], ['app/Broken.php']);

		$output->emitError('SomeCheck', 'app/Broken.php', 3, 'Test.Error', 'bad');
		$output->recordAnalyzedFile('/base/app/Broken.php');

		self::assertSame(['app/Broken.php' => 1], $this->renderTestCases($output));
	}

	public function testRecordAnalyzedFileYieldsToErrorReportedLater() : void {
		$output = $this->makeDiffOutput(['Test.Error'], ['app/Late.php']);

		$output->recordAnalyzedFile('/base/app/Late.php');
		$output->emitError('SomeCheck', 'app/Late.php', 3, 'Test.Error', 'bad');

		self::assertSame(['app/Late.php' => 1], $this->renderTestCases($output));
	}

	public function testRecordAnalyzedFilePassesFileWhoseErrorsAreNotEmitted() : void {
		$output = $this->makeDiffOutput(['Other.Error'], ['app/Quiet.php']);

		$output->emitError('SomeCheck', 'app/Quiet.php', 3, 'Test.Error', 'not in the emit list');
		$output->recordAnalyzedFile('/base/app/Quiet.php');

		self::assertSame(['app/Quiet.php' => 0], $this->renderTestCases($output));
	}

	/**
	 * @param string[] $emit      Error names to emit
	 * @param string[] $diffFiles Base-path-relative files the diff changes
	 */
	private function makeDiffOutput(array $emit, array $diffFiles) : XUnitOutput {
		$config = new class('', $emit, ['basePath' => '/base/']) extends TestConfig {
			public ?UnifiedDiffFilter $testFilter = null;

			public function getFilter() : ?UnifiedDiffFilter {
				return $this->testFilter;
			}
		};
		$config->testFilter = new UnifiedDiffFilter(array_fill_keys($diffFiles, [[1, 5]]));
		return new XUnitOutput($config);
	}

	/**
	 * @return array<string, int> Test case name => number of <failure> children.
	 */
	private function renderTestCases(XUnitOutput $output) : array {
		ob_start();
		$output->renderResults();
		$xml = simplexml_load_string(ob_get_clean());
		$cases = [];
		foreach ($xml->xpath('//testcase') as $case) {
			$cases[(string)$case['name']] = count($case->failure);
		}
		return $cases;
	}

}
