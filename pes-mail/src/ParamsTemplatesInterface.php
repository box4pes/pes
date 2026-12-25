<?php

namespace Pes\Mail;

/**
 * Kontrakt registru šablon parametrů mailu.
 *
 * Konkrétní SMTP hosty, účty a hesla dodává aplikace. Pes drží jen API
 * `params($name)` a návratový typ `AssemblyInterface`.
 */
interface ParamsTemplatesInterface {

    public static function params(string $name): AssemblyInterface;
}
