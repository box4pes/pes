<?php

namespace Pes\Mail;

/**
 * Společná cache a lookup pro registr šablon parametrů mailu.
 *
 * Potomek v aplikaci implementuje `create($name)` a vrací `Assembly`
 * s konkrétními hodnotami. Cache je klíčovaná třídou potomka, aby
 * produkční a testovací registr nesdílely stejné instance.
 */
abstract class ParamsTemplatesAbstract implements ParamsTemplatesInterface {

    /** @var array<class-string, array<string, AssemblyInterface>> */
    private static array $cache = [];

    final public static function params(string $name): AssemblyInterface {
        $class = static::class;
        if (!isset(self::$cache[$class][$name])) {
            self::$cache[$class][$name] = static::create($name);
        }
        return self::$cache[$class][$name];
    }

    abstract protected static function create(string $name): AssemblyInterface;
}
