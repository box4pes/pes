<?php

namespace Pes\Mail\Tests;

use InvalidArgumentException;
use Pes\Mail\Assembly;
use Pes\Mail\Assembly\Host;
use Pes\Mail\AssemblyInterface;
use Pes\Mail\ParamsTemplatesAbstract;
use Pes\Mail\ParamsTemplatesInterface;
use PHPUnit\Framework\TestCase;

/**
 * Cache a lookup abstraktního registru šablon — bez konkrétních SMTP hodnot.
 */
class ParamsTemplatesAbstractTest extends TestCase {

    public function testParamsReturnsAssemblyFromCreate(): void {
        $assembly = ParamsTemplatesAbstractTestDoubleA::params('alpha');
        $this->assertInstanceOf(AssemblyInterface::class, $assembly);
        $this->assertSame('alpha.example.test', $assembly->getHost()?->getHost());
    }

    public function testParamsCachesByNameOnSameClass(): void {
        $first = ParamsTemplatesAbstractTestDoubleA::params('cache-once');
        $second = ParamsTemplatesAbstractTestDoubleA::params('cache-once');
        $this->assertSame($first, $second);
        $this->assertSame(1, ParamsTemplatesAbstractTestDoubleA::$createCalls['cache-once'] ?? 0);
    }

    public function testCacheIsKeyedByConcreteClass(): void {
        $fromA = ParamsTemplatesAbstractTestDoubleA::params('shared');
        $fromB = ParamsTemplatesAbstractTestDoubleB::params('shared');
        $this->assertNotSame($fromA, $fromB);
        $this->assertSame('a.example.test', $fromA->getHost()?->getHost());
        $this->assertSame('b.example.test', $fromB->getHost()?->getHost());
    }

    public function testUnknownNameSurfacesCreateFailure(): void {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Unknown mail params template 'missing'.");
        ParamsTemplatesAbstractTestDoubleA::params('missing');
    }

    public function testAbstractImplementsInterface(): void {
        $this->assertTrue(is_subclass_of(ParamsTemplatesAbstract::class, ParamsTemplatesInterface::class));
        $this->assertFalse(class_exists(\Pes\Mail\ParamsTemplates::class));
    }
}

class ParamsTemplatesAbstractTestDoubleA extends ParamsTemplatesAbstract {

    /** @var array<string, int> */
    public static array $createCalls = [];

    protected static function create(string $name): AssemblyInterface {
        self::$createCalls[$name] = (self::$createCalls[$name] ?? 0) + 1;
        $host = match ($name) {
            'alpha' => 'alpha.example.test',
            'cache-once' => 'cache.example.test',
            'shared' => 'a.example.test',
            default => throw new InvalidArgumentException("Unknown mail params template '$name'."),
        };
        return (new Assembly())->setHost((new Host())->setHost($host));
    }
}

class ParamsTemplatesAbstractTestDoubleB extends ParamsTemplatesAbstract {

    protected static function create(string $name): AssemblyInterface {
        $host = match ($name) {
            'shared' => 'b.example.test',
            default => throw new InvalidArgumentException("Unknown mail params template '$name'."),
        };
        return (new Assembly())->setHost((new Host())->setHost($host));
    }
}
