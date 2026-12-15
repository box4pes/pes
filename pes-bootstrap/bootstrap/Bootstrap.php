<?php

use Pes\Logger\FileLogger;



#### Bootstrap ####
#
# Počáteční nastavení auloloderu, prostředí, error a exception handlerů
#
####
$bootstrapLoggerArray = [];
// Pro nastavení konstant pro ostatní části bootstrapu se načítá soubor BootstrapDefaults.php
// Pro uživatelské nastavení konstant a případně i globálních proměnných pro ostatní části bootstrapu umístěte
// do sůožky aplikace definované konstantou PES_BOOTSTRAP_SETINGS_PATH
// soubor BootstrapSet.php (jako vzor můžeze použít BootstrapSetDefault.php).
// Nastavení v tomto souboru mají přednost před nastaveními v BootstrapDefaults.php (Použije se jako první).
include __DIR__ . "/SetBootstrapSettingsPath.php";
$bootstrapLoggerArray[] = "Bootstrap: include SetBootstrapSettingsPath.php -> define(\"PES_BOOTSTRAP_SETINGS_PATH\";".PES_BOOTSTRAP_SETINGS_PATH.")";
$bootstrapVar = getcwd()."/".PES_BOOTSTRAP_SETINGS_PATH."SetBootstrap.php";
if (is_readable($bootstrapVar)) {
    $bootstrapLoggerArray[] = "Bootstrap: file $bootstrapVar found, include SetBootstrap settings.";
    include $bootstrapVar;
} else {
    $bootstrapLoggerArray[] = "Bootstrap: no file $bootstrapVar found, don't include custom project SetBootstrap settings.";
}
$bootstrapLoggerArray[] = "Bootstrap: include SetBootstrapDefaults.php";
include __DIR__ . "/SetBootstrapDefaults.php";   // definuje nedefinované konstanty

#### autoloader #####
#
# Je třeba volat autoloader - v dalších částech jsou používány objekty
# Soubor RegisterAutoloader.php musí nýt umístěn v kořenovém adresáři aplikace (např. vedle kořenového souboru aplikace index.php).
# Pokud chybí, nouzově načte composer autoload ze složky Pes pro objekty v Bootstrap.
#
####

$bootstrapVar = getcwd()."/".PES_BOOTSTRAP_SETINGS_PATH."RegisterAutoloader.php";
if (is_readable($bootstrapVar)) {
    $bootstrapLoggerArray[] = "Bootstrap: include $bootstrapVar";
    include $bootstrapVar;
} else {// nouzově načte composer autoload ze složky Pes pro objekty v Bootstrap
    $bootstrapVar = substr(__DIR__, 0, strrpos(str_replace("\\", "/", __DIR__), "vendor/")+7)."autoload.php";
    if (is_readable ($bootstrapVar)) {
        $bootstrapLoggerArray[] = "Bootstrap: include $bootstrapVar";
        include $bootstrapVar;
    }
}

#### globální proměnné ####
#
####

include __DIR__ . "/SetGlobals.php";

#### logy ####
#
# Nastaví bázovou cestu, na které budou všechny cesty k logům při použití Pes FileLogger v aplikaci.
# Zapíše Bootstrap.log o průběhu bosavadních akcí Bootstrapu.
#
####
if (defined('PES_BOOTSTRAP_LOGS_BASE_PATH')) {
    FileLogger::setBaseLogsDirectory(PES_BOOTSTRAP_LOGS_BASE_PATH);
} else {
    FileLogger::setBaseLogsDirectory(getcwd());
}

if (defined('PES_PANIC_LOG_FILE') && is_string(PES_PANIC_LOG_FILE) && PES_PANIC_LOG_FILE !== '') {
    FileLogger::setPanicLogFile(PES_PANIC_LOG_FILE);
}

if (defined('PES_DEVELOPMENT')) {
    $bootstrapLogger = FileLogger::getInstance(PES_BOOTSTRAP_LOGS_PATH, 'Bootstrap.log', FileLogger::REWRITE_LOG);
    foreach ($bootstrapLoggerArray as $bootstrapLoggerItem) {
        $bootstrapLogger->info($bootstrapLoggerItem);
    }
} else {
    $bootstrapLogger = NULL;
}
unset($bootstrapLoggerArray);
unset($bootstrapLoggerItem);
unset($bootstrapVar);

#### kontrola a nastavení prostředí ####
#
####

// doporučení k nastavené PHP (php.ini)
include __DIR__ . "/CheckPhpIni.php";
// časké timezone a locale
include __DIR__ . "/SetCzechZone.php";
// error reporting, error handlery, exception handlery
include __DIR__ . "/SetErrorHandling.php";
// Asserce (zend.assertions´) a expektace (assert.exception) nastavované podle stroje, na kterém kód běží - dáno globálními proměnnými
// include __DIR__ . "/SetAssertionsExpectations.php";

unset($bootstrapLogger);
