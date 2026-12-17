<?php

namespace BambooHR\Guardrail;

/**
 * Guardrail.  Copyright (c) 2016-2017, Jonathan Gardiner and BambooHR.
 * Apache 2.0 License
 */

use BambooHR\Guardrail\Phases\IndexingPhase;
use BambooHR\Guardrail\Phases\AnalyzingPhase;
use BambooHR\Guardrail\Exceptions\InvalidConfigException;

/**
 * Class CommandLineRunner
 *
 * @package BambooHR\Guardrail
 */
class CommandLineRunner {
	public const ERROR_MASK = E_WARNING | E_ERROR | E_USER_ERROR | E_USER_WARNING;

	/**
	 * Environment variable that turns on strict error reporting. When it is set to "1", every PHP warning, notice
	 * and deprecation is reported on stderr. Used by `make index` / `make analyze` so Guardrail's own CI fails
	 * on them, without changing behavior for users running the phar on newer PHP versions.
	 */
	public const STRICT_ERRORS_ENV = 'GUARDRAIL_STRICT_ERRORS';
	/**
	 * usage
	 *
	 * @return void
	 */
	public function usage(): void {
		echo "
Usage: php guardrail.phar [-a] [-i] [-n #] [--format xunit|text] [-o output_file_name] [-p #/#] [--timings] config_file

where: -p #/#                               = Define the number of partitions and the current partition.
                                Use for multiple hosts. Example: -p 1/4
                                
       --format {format}                    = Use \"xunit\" format or a more console friendly \"text\" format                          

       -n #                                 = number of child process to run.
                                              Use for multiple processes on a single host.

       -a                                   = run the \"analyze\" operation

       -i                                   = run the \"index\" operation.
                                              Defaults to yes if using in memory index.       
        
       -j                                   = prefer json index

       -m                                   = prefer in memory index (only available when -n=1 and -p=1/1)

       -o output_file_name                  = Output results to the specified filename

       --metric-output                      = Output results to the specified filename

       --symbol-table-output                = Output results to the specified filename

       -v                                   = Increase verbosity level.  Can be used once or twice.

       -h  or --help                        = Ignore all other options and show this page.
       
       -l  or --list                        = Ignore all other options and list standard test names.

       --timings                            = Output a summary of how long each check ran for.
       --version or -V                      = Display current name and version";
	}

	/**
	 * run
	 *
	 * @param array $argv The list of args
	 *
	 * @return void
	 */
	public function run(array $argv): void {

		set_time_limit(0);
		date_default_timezone_set("UTC");
		$strict = getenv(self::STRICT_ERRORS_ENV) === '1';
		error_reporting($strict ? E_ALL : self::ERROR_MASK);

		set_exception_handler(function (\Throwable $exception) {
			echo "Uncaught exception : " . $exception->getMessage() . "\n";
			echo $exception->getTraceAsString() . "\n";
			exit(1);
		});

		set_error_handler([__CLASS__, 'handleErrors'], $strict ? E_ALL : self::ERROR_MASK);

		if (!extension_loaded("pcntl")) {
			echo "Guardrail requires the pcntl extension, which is not loaded.\n";
			exit(1);
		}

		try {
			$config = new Config($argv);
		} catch (InvalidConfigException $exception) {
			$this->usage();
			exit(1);
		}

		$output = match ($config->getOutputFormat()) {
			'text'   => new \BambooHR\Guardrail\Output\ConsoleOutput($config),
			'counts' => new \BambooHR\Guardrail\Output\CountsOutput($config),
			'csv'    => new \BambooHR\Guardrail\Output\CsvOutput($config),
			default  => new \BambooHR\Guardrail\Output\XUnitOutput($config)
		};

		if ($config->shouldIndex()) {
			$output->outputExtraVerbose("Indexing\n");
			$indexer = new IndexingPhase($config, $output);
			$indexer->run($config, $output);
			$output->outputExtraVerbose("\nDone\n\n");
			//$output->renderResults();
			exit(0);
		}

		if ($config->shouldAnalyze()) {
			$analyzer = new AnalyzingPhase();
			$output->outputExtraVerbose("Analyzing\n");

			$exitCode = $analyzer->run($config, $output);
			$output->outputVerbose("\n");
			$output->outputExtraVerbose("Done\n\n");
			$output->renderResults();

			if ($config->shouldOutputTimings()) {
				$timings = $analyzer->getTimingResults();
				$totalTime = array_sum(array_column($timings, 'time'));
				foreach ($timings as $class => $values) {
					$time = $values['time'];
					$count = $values['count'];
					printf("%-60s %4.1f s %4.1f%% %10s calls %5.2f ms/call \n", $class, $time, $time / $totalTime * 100, number_format($count, 0), $time / $count * 1000);
				}

				printf("Total = %d:%04.1f CPU time\n", intval($totalTime / 60), $totalTime - floor($totalTime / 60) * 60);
			}
			exit($exitCode);
		}
	}

	/**
	 * Reports the error on stderr. Errors in ERROR_MASK end the run with exit code 1; anything else (only
	 * reported in strict mode) is printed and the run continues, so that every issue is listed at once.
	 *
	 * @param int    $errno
	 * @param string $errstr
	 * @param string $errfile
	 * @param int    $errline
	 * @return bool
	 */
	public static function handleErrors(int $errno, string $errstr, string $errfile, int $errline): bool {
		// Errors silenced with @ (or otherwise outside the current error_reporting level) are ignored.
		// In PHP 8, @ masks error_reporting() down to the fatal error types, so this check covers it.
		if (!(error_reporting() & $errno)) {
			return true;
		}
		fwrite(STDERR, self::errorTypeName($errno) . ": $errstr in $errfile on line $errline\n");
		if ($errno & self::ERROR_MASK) {
			exit(1);
		}
		return true;
	}

	/**
	 * @param int $errno
	 * @return string
	 */
	private static function errorTypeName(int $errno): string {
		return match ($errno) {
			E_WARNING, E_USER_WARNING => 'PHP Warning',
			E_NOTICE, E_USER_NOTICE => 'PHP Notice',
			E_DEPRECATED, E_USER_DEPRECATED => 'PHP Deprecated',
			E_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR => 'PHP Error',
			default => "PHP error $errno",
		};
	}
}
