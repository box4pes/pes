<?php

namespace Pes\Model\Dao;

use PHPUnit\Framework\TestCase;

use Pes\Database\Handler\Account;
use Pes\Database\Handler\ConnectionInfo;
use Pes\Database\Handler\DbTypeEnum;
use Pes\Database\Handler\DsnProvider\DsnProviderMysql;
use Pes\Database\Handler\OptionsProvider\OptionsProviderMysql;
use Pes\Database\Handler\AttributesProvider\AttributesProvider;
use Pes\Database\Handler\Handler;
use Pes\Model\Builder\Sql;
use Pes\Model\RowData\RowData;
use Pes\Model\Dao\Exception\DaoKeyVerificationFailedException;
use Pes\Logger\FileLogger;

/**
 * Fixture DAO: person table with application-level key verification (number).
 */
class PersonKeyVerifiedDao extends DaoEditAbstract implements DaoEditKeyDbVerifiedInterface {

    public function getPrimaryKeyAttributes(): array {
        return ['number'];
    }

    public function getAttributes(): array {
        return ['number', 'name', 'surname'];
    }

    public function getTableName(): string {
        return 'person';
    }
}

/**
 * Ownership of begin/commit/rollback in execInsertWithKeyVerification.
 */
class DaoEditKeyVerificationTransactionTest extends TestCase {

    const DB_NAME = 'pes';
    const DB_HOST = 'localhost';
    const DB_PORT = '3306';
    const CHARSET_UTF8 = 'utf8';
    const COLLATION_UTF8 = 'utf8_czech_ci';
    const USER = 'pes_tester';
    const PASS = 'pes_tester';

    private FileLogger $logger;

    public function setUp(): void {
        $dsn = 'mysql:host=' . self::DB_HOST . ';dbname=' . self::DB_NAME;
        $dbh = new \PDO($dsn, self::USER, self::PASS, [\PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES 'UTF8'"]);
        $dbh->exec('DELETE FROM person');
        $dbh->exec('INSERT INTO person (number, name, surname) VALUES (1, "Adam","Adamov")');

        FileLogger::setBaseLogsDirectory('../Tests_logs/');
        $this->logger = FileLogger::getInstance(
            'LogsFromDaoKeyVerificationTests/',
            str_replace('\\', '_', get_called_class()) . '.log',
            FileLogger::REWRITE_LOG
        );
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
        $attributesProvider = new AttributesProvider();
        $attributesProvider->setLogger($this->logger);
        return new Handler($user, $connectionInfo, $dsnProvider, $optionsProvider, $attributesProvider, $this->logger);
    }

    private function createDao(Handler $handler): PersonKeyVerifiedDao {
        return new PersonKeyVerifiedDao($handler, new Sql(), RowData::class);
    }

    private function newPersonRow(int $number, string $name, string $surname): RowData {
        $row = new RowData();
        $row['number'] = $number;
        $row['name'] = $name;
        $row['surname'] = $surname;
        return $row;
    }

    public function testOwnsTransactionHappyPathCommits(): void {
        $handler = $this->createHandler();
        $dao = $this->createDao($handler);

        $this->assertFalse($handler->inTransaction());
        $ok = $dao->insert($this->newPersonRow(10, 'Eva', 'Novak'));
        $this->assertTrue($ok);
        $this->assertFalse($handler->inTransaction());

        $count = (int) $handler->query('SELECT COUNT(*) FROM person WHERE number = 10')->fetchColumn();
        $this->assertSame(1, $count);
    }

    public function testOwnsTransactionDuplicateRollsBackAndEndsTxn(): void {
        $handler = $this->createHandler();
        $dao = $this->createDao($handler);

        $this->expectException(DaoKeyVerificationFailedException::class);
        try {
            $dao->insert($this->newPersonRow(1, 'Dup', 'Key'));
        } finally {
            $this->assertFalse($handler->inTransaction());
        }
    }

    public function testOuterTransactionStaysOpenAfterInsert(): void {
        $handler = $this->createHandler();
        $dao = $this->createDao($handler);

        $handler->beginTransaction();
        $this->assertTrue($handler->inTransaction());

        $ok = $dao->insert($this->newPersonRow(20, 'Outer', 'Txn'));
        $this->assertTrue($ok);
        $this->assertTrue($handler->inTransaction(), 'Outer transaction must stay open after verified insert');

        $handler->rollBack();
        $this->assertFalse($handler->inTransaction());

        $count = (int) $handler->query('SELECT COUNT(*) FROM person WHERE number = 20')->fetchColumn();
        $this->assertSame(0, $count, 'Outer rollback must undo the nested insert');
    }

    public function testOuterTransactionStaysOpenAfterDuplicateKey(): void {
        $handler = $this->createHandler();
        $dao = $this->createDao($handler);

        $handler->beginTransaction();
        $this->assertTrue($handler->inTransaction());

        try {
            $dao->insert($this->newPersonRow(1, 'Dup', 'Outer'));
            $this->fail('Expected DaoKeyVerificationFailedException');
        } catch (DaoKeyVerificationFailedException $e) {
            $this->assertTrue($handler->inTransaction(), 'Outer transaction must stay open after verification failure');
        }

        $handler->rollBack();
        $this->assertFalse($handler->inTransaction());
    }

    public function testOuterTransactionCommitPersistsInsert(): void {
        $handler = $this->createHandler();
        $dao = $this->createDao($handler);

        $handler->beginTransaction();
        $dao->insert($this->newPersonRow(30, 'Keep', 'Me'));
        $this->assertTrue($handler->inTransaction());
        $handler->commit();
        $this->assertFalse($handler->inTransaction());

        $count = (int) $handler->query('SELECT COUNT(*) FROM person WHERE number = 30')->fetchColumn();
        $this->assertSame(1, $count);
    }
}
