<?php

declare(strict_types=1);

namespace BambooHR\Guardrail\Tests\units\Phases\Processes\Parent;

use BambooHR\Guardrail\Metrics\MetricOutputInterface;
use BambooHR\Guardrail\Output\OutputInterface;
use BambooHR\Guardrail\Phases\Processes\Parent\AnalyzingParentProcess;
use PHPUnit\Framework\TestCase;

class AnalyzingParentProcessTest extends TestCase {

	public function testAnalyzedMessageReportsFileAsPassedWithSpacesKept() : void {
		$output = $this->createMock(OutputInterface::class);
		$output->method('getErrorCounts')->willReturn(['total' => 0, 'displayed' => 0]);
		$output->expects($this->once())->method('emitPassedFile')->with('/base/app/My File.php');
		$process = new AnalyzingParentProcess([], 1, $output, $this->createMock(MetricOutputInterface::class));

		socket_create_pair(AF_UNIX, SOCK_STREAM, 0, $pair);
		try {
			$process->handleClientMessage($pair[0], 'ANALYZED', '10', '/base/app/My', 'File.php');
		} finally {
			socket_close($pair[0]);
			socket_close($pair[1]);
		}
	}

	public function testOtherMessagesDoNotReportPassedFiles() : void {
		$output = $this->createMock(OutputInterface::class);
		$output->expects($this->never())->method('emitPassedFile');
		$process = new AnalyzingParentProcess([], 1, $output, $this->createMock(MetricOutputInterface::class));

		socket_create_pair(AF_UNIX, SOCK_STREAM, 0, $pair);
		try {
			$process->handleClientMessage($pair[0], 'VERBOSE', 'hello');
		} finally {
			socket_close($pair[0]);
			socket_close($pair[1]);
		}
	}
}
