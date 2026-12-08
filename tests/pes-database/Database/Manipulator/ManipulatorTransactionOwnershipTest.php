<?php

namespace Pes\Database\Manipulator;

use PHPUnit\Framework\TestCase;

use Pes\Database\Handler\Account;
use Pes\Database\Handler\ConnectionInfo;
use Pes\Database\Handler\DbTypeEnum;
use Pes\Database\Handler\DsnProvider\DsnProviderMysql;
use Pes\Database\Handler\OptionsProvider\OptionsProviderMysql;
use Pes\Database\Handler\AttributesProvider\AttributesProviderNull;
use Pes\Database\Handler\Handler;
use Pes\Logger\FileLogger;
use Psr\Log\NullLogger;

/**
 * Ownership of begin/commit/rollback around Manipulator INSERT phase.
 *
 * Note: CREATE/DROP TABLE are DDL and end any prior MySQL/MariaDB transaction
 * via implicit commit before the INSERT transaction begins.
 */
class ManipulatorTransactionOwnershipTest extends TestCase {

    const DB_NAME = 'pes';
    const DB_HOST = 'localhost';
    const DB_PORT = '3306';
    const CHARSET_UTF8 = 'utf8';
    const COLLATION_UTF8 = 'utf8_czech_ci';
    const USER = 'pes_tester';
    const PASS = 'pes_tester';

    private const SOURCE = 'person';
    private const TARGET = 'person_copy_own_test';

    private FileLogger $logger;

    public function setUp(): void {
        $dsn = 'mysql:host=' . self::DB_HOST . ';dbname=' . self::DB_NAME;
        $dbh = new \PDO($dsn, self::USER, self::PASS, [\PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES 'UTF8'"]);
        $dbh->exec('DROP TABLE IF EXISTS ' . self::TARGET);
        $dbh->exec('DELETE FROM person');
        $dbh->exec('INSERT INTO person (number, name, surname) VALUES (1, "Adam","Adamov")');
        $dbh->exec('INSERT INTO person (number, name, surname) VALUES (2, "Bozena","Bozenova")');

        FileLogger::setBaseLogsDirectory('../Tests_logs/');
        $this->logger = FileLogger::getInstance(
            'LogsFromManipulatorOwnershipTests/',
            str_replace('\\', '_', get_called_class()) . '.log',
            FileLogger::REWRITE_LOG
        );
    }

    public function tearDown(): void {
        $dsn = 'mysql:host=' . self::DB_HOST . ';dbname=' . self::DB_NAME;
        $dbh = new \PDO($dsn, self::USER, self::PASS, [\PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES 'UTF8'"]);
        $dbh->exec('DROP TABLE IF EXISTS ' . self::TARGET);
    }

    private function createHandler(): Handler {
        $user = new Account(self::USER, self::PASS);
        $connectionInfo = new ConnectionInfo(
            DbTypeEnum::MySQL,
            self::DB_HOST,
            self::DB_NAME,
            self::CHARSET_UTF8,
            self::COLLATION_UTF8,
            self::DB_PORT
        );
        $dsnProvider = new DsnProviderMysql();
        $dsnProvider->setLogger($this->logger);
        $optionsProvider = new OptionsProviderMysql();
        $optionsProvider->setLogger($this->logger);
        $attributesProvider = new AttributesProviderNull();
        $attributesProvider->setLogger($this->logger);
        return new Handler($user, $connectionInfo, $dsnProvider, $optionsProvider, $attributesProvider, $this->logger);
    }

    public function testCopyTableOwnsTransactionAndCommits(): void {
        $handler = $this->createHandler();
        $manipulator = new Manipulator($handler, new NullLogger());

        $this->assertFalse($handler->inTransaction());
        $ok = $manipulator->copyTable(self::SOURCE, self::TARGET);
        $this->assertTrue($ok);
        $this->assertFalse($handler->inTransaction());

        $count = (int) $handler->query('SELECT COUNT(*) FROM ' . self::TARGET)->fetchColumn();
        $this->assertSame(2, $count);
    }

    public function testReplaceTableOwnsTransactionAndCommits(): void {
        $handler = $this->createHandler();
        $manipulator = new Manipulator($handler, new NullLogger());

        $handler->exec('CREATE TABLE ' . self::TARGET . ' LIKE ' . self::SOURCE);

        $this->assertFalse($handler->inTransaction());
        $ok = $manipulator->replaceTable(self::SOURCE, self::TARGET);
        $this->assertTrue($ok);
        $this->assertFalse($handler->inTransaction());

        $count = (int) $handler->query('SELECT COUNT(*) FROM ' . self::TARGET)->fetchColumn();
        $this->assertSame(2, $count);
    }
}
