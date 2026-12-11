<?php

namespace Pes\Database\Handler;

use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use ReflectionClass;
use Throwable;
use UnexpectedValueException;

/**
 * safeExceptionHandler must not crash when building the error message
 * (e.g. when zend.exception_ignore_args omits frame args → null for array_map).
 */
class HandlerSafeExceptionHandlerTest extends TestCase {

    private ?string $previousIgnoreArgs = null;

    protected function setUp(): void {
        $this->previousIgnoreArgs = ini_get('zend.exception_ignore_args');
        ini_set('zend.exception_ignore_args', '1');
    }

    protected function tearDown(): void {
        if ($this->previousIgnoreArgs !== null) {
            ini_set('zend.exception_ignore_args', $this->previousIgnoreArgs);
        }
        $loggerProp = (new ReflectionClass(Handler::class))->getProperty('safeExceptionHandlerLogger');
        $loggerProp->setAccessible(true);
        $loggerProp->setValue(null, null);
    }

    public function testSafeExceptionHandlerSurvivesMissingTraceArgs(): void {
        $logger = new class extends AbstractLogger {
            public array $criticalMessages = [];

            public function log($level, string|\Stringable $message, array $context = []): void {
                if ($level === 'critical') {
                    $this->criticalMessages[] = (string) $message;
                }
            }
        };

        $loggerProp = (new ReflectionClass(Handler::class))->getProperty('safeExceptionHandlerLogger');
        $loggerProp->setAccessible(true);
        $loggerProp->setValue(null, $logger);

        $exception = $this->exceptionWithArgsOmitted('db connect failed', 'secret-user', 'secret-pass');

        $framesMissingArgs = 0;
        foreach ($exception->getTrace() as $frame) {
            if (!array_key_exists('args', $frame) || $frame['args'] === null) {
                $framesMissingArgs++;
            }
        }
        $this->assertGreaterThan(
            0,
            $framesMissingArgs,
            'Expected at least one trace frame with missing/null args (zend.exception_ignore_args=1); got ini='
            .ini_get('zend.exception_ignore_args')
        );

        try {
            Handler::safeExceptionHandler($exception);
            $this->fail('Expected UnexpectedValueException');
        } catch (UnexpectedValueException $rethrown) {
            $this->assertSame($exception, $rethrown->getPrevious());
            $this->assertStringContainsString('Problém s připojením k databázi', $rethrown->getMessage());
        } catch (Throwable $unexpected) {
            $this->fail('safeExceptionHandler crashed while handling: '.$unexpected::class.': '.$unexpected->getMessage());
        }

        $this->assertNotEmpty($logger->criticalMessages);
        $this->assertStringContainsString('db connect failed', $logger->criticalMessages[0]);
    }

    public function testVarPrintAcceptsNullAndScalars(): void {
        $method = (new ReflectionClass(Handler::class))->getMethod('varPrint');
        $method->setAccessible(true);
        $this->assertIsString($method->invoke(null, null));
        $this->assertIsString($method->invoke(null, 'secret'));
        $this->assertIsString($method->invoke(null, ['a', 1]));
    }

    private function exceptionWithArgsOmitted(string $message, string $user, string $pass): \Exception {
        try {
            $this->throwWithSecrets($message, $user, $pass);
        } catch (\Exception $e) {
            return $e;
        }
        throw new \RuntimeException('unreachable');
    }

    private function throwWithSecrets(string $message, string $user, string $pass): void {
        throw new \RuntimeException($message.' for '.$user);
    }
}
