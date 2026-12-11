<?php
/**
 * Základní handler objekt pro SQL databáze. Využívá hotovou abstrakci PHP PDO a jde o adapter a wrapper pro PDO.
 * Pro vytvoření instance využívá dsn provider, který musí generovat dsn pro připojení k databázi, options provider, který pokytuje options pro volání PDO
 * konstruktoru (před vytvořením PDO) a attribute setter, který může nastavit atrinuty vytvořeného objektu (po vytvoření PDO).
 * Objekt implementuje všechny metody PDO (jako wrapper) a přidává metody vlastní (jako adapter).
 *
 * @author pes2704
 */
namespace Pes\Database\Handler;

use PDO;
use PDOException;
use Throwable;
use Pes\Database\Handler\AccountInterface;
use Pes\Database\Handler\ConnectionInfoInterface;
use Pes\Database\Handler\DsnProvider\DsnProviderInterface;
use Pes\Database\Handler\OptionsProvider\OptionsProviderInterface;
use Pes\Database\Handler\AttributesProvider\AttributesProviderInterface;
use Pes\Database\Statement\StatementInterface;

use Psr\Log\LoggerInterface;
use Psr\Log\LoggerAwareInterface;


class Handler implements HandlerInterface { //extends PDO {   // // 
    private const UNSUPPORTED_ATTRIBUTE_MESSAGE = 'driver does not support that attribute';

    /**
     * 
     * @var PDO
     */
    private $connection;
    
    /**
     *
     * @var LoggerInterface
     */
    protected $logger;

    /**
     * Uschovaná hodnota pro identifikaci handleru při logování a debugování
     * @var string
     */
    protected $dbName;

    /**
     * Uschovaná hodnota pro identifikaci handleru při logování a derbugování
     * @var string
     */
    protected $dbHost;

    /**
     * Čítač instancí pro logování
     * @var int
     */
    protected static $handlerCounter=0;

    private $handlerNumber;

    /**
     *
     * @var LoggerInterface
     */
    private static $safeExceptionHandlerLogger;

//    use SecurityContextObjectTrait;  //zdá se, že PDO má final public function __sleep() ačkoli v dolimentaci není nic (jen v Nette APi dokumentaci ??)

    /**
     * Konstruktor, přijímá povinné instanční proměnné objekty ConnectionInfo, DsnProvider, OptionsProvider, AttributesProvider a Logger.
     * Pokud některý z těchto objektů není potřeba i tak je nutné jej dodat a pro tento účel lze použít Null varianty těchto objektů.
     *
     * <b>Bezpečnostní rizika:</b>
     * Objekt User obsahuje informace pro připojení - jméno a heslo. Zde je bezpečnostní riziko, protože lze takový objekt někde omylem zobrazit.
     * Handler je obvykle používán na mnoha místech aplikace a často "globálně" dostupný. Proto handler objekt User neukládá a jen použije pro
     * vytvoření rodičovského PDO objektu.
     *
     * Objekt ConnectionInfo také obsahuje citlivé informace a je použit v handleru a také při volání metod objektů DsnProvider, OptionsProvider, AttributesProvider
     * Pproto je žádoucí, aby ani tyto objekty ConnectionInfo ani citlivé informace z něj neukládaly.
     *
     * @param AccountInterface $account Objekt obsahuje parametry uživatele pro připojení k databázi
     * @param ConnectionInfoInterface $connectionInfo Objekt obsahuje všechny parametry připojení k databázi mimo uživatele a hesla
     * @param DsnProviderInterface $dsnProvider Provider vytváří dsn řetězec pro vytvoření Handleru (PDO)
     * @param OptionsProviderInterface $optionsProvider Provider poskytuje pole options pro nastavení options při vytváření Handleru (PDO).
     * @param AttributesProviderInterface $attributesProvider Provider poskytuje pole atributů pro nastavení atributů Handleru (PDO) po jeho vytvoření
     * @param LoggerInterface $constructorExceptionsLogger Psr Logger pro logování výjimek při instancování handleru (tedy i PDO)
     */
    public function __construct(AccountInterface $account,
                                ConnectionInfoInterface $connectionInfo,
                                DsnProviderInterface $dsnProvider,
                                OptionsProviderInterface $optionsProvider,
                                AttributesProviderInterface $attributesProvider,
                                LoggerInterface $constructorExceptionsLogger
            ) {
        $this->handlerNumber = ++self::$handlerCounter;
        self::$safeExceptionHandlerLogger = $constructorExceptionsLogger;  // pokud dojde k výjimce v konstruktoru, není objekt, není $this
        $this->dbName = $connectionInfo->getDbName();
        $this->dbHost = $connectionInfo->getDbHost();
        $this->logger = $constructorExceptionsLogger;

        // Z bezpečnostních důvodů connection info nemá getter pro pass a hodnota private vlastnosti pass se zde získává reflexí.
        // Tato hodnota se předává přímo do PDO, v objektu se neukládá.
        $rc = new \ReflectionClass($account);
        try {
            $userNameProperty = $rc->getProperty('name');
            $userPassProperty = $rc->getProperty('pass');
        } catch (\ReflectionException $re) {
            // Pravděpodobně se změnilo jméno vlastnosti name nebo pass ve třídě User
            throw new \UnexpectedValueException('Nepodařilo se získat skryté údaje z objektu User.');
        }
        $userNameProperty->setAccessible(TRUE);
        $userNameValue = $userNameProperty->getValue($account);
        $userNameProperty->setAccessible(FALSE);
        $userPassProperty->setAccessible(TRUE);
        $userPassValue = $userPassProperty->getValue($account);
        $userPassProperty->setAccessible(FALSE);
        // před voláním PDO nastaví vlastní exception handler
        $old = set_exception_handler(array(__CLASS__, 'safeExceptionHandler'));
//        parent::__construct(
        $this->connection = PDO::connect(
                $dsnProvider->getDsn($connectionInfo),
                $userNameValue,
                $userPassValue,
                $optionsProvider->getOptionsArray($connectionInfo));
        unset($userNameValue);
        unset($userPassValue);
        // po volání PDO vrátí zpět předchozí exception handler
        restore_exception_handler();
        $this->logger->debug("Vytvořen database handler {info}, name {name}, host {host}.", ['info'=>$this->getInstanceInfo(), 'name'=>$this->dbName, 'host'=>$this->dbHost]);
        if ($attributesProvider) {
            $this->setAttributes($attributesProvider->getAttributesArray());  // loguje se v metodě
        }
   }

    /**
     * PRIVÁTNÍ Metoda se pokusí nastavit handleru atributy voláním PDO metody setAttrinutes().
     * Pokud se nepodaří některý atribut nastavit, metoda vyhazuje výjimku.
     * Pokud výjimka nastala díky chybě 'SQLSTATE[IM001]: Driver does not support this function: driver does not support that attribute',
     * pak metoda doplní zprávu ve výjimce o podrobný důvod.
     *
     * @param array $attributes
     * @throws \RuntimeException
     */
    private function setAttributes($attributes) {
        foreach ($attributes as $key => $value) {
            $succ = $this->connection->setAttribute($key, $value);
        }
    }

    /**
     * Metoda ověřuje funkčnost nastavení všech existujících atributů PDO. Pokusí se z handleru načíst postupně všechny atributy,
     * které PDO může mít dle dokumentace a ukládá jejich aktuální hodnoty pro výpis. Pokud přečtení atributu selže, metoda z odchytnuté výjimky zjišťuje,
     * zda příčinou je, že použitý interpret php daný atribut nepodporuje. V takovém případě uloží zprávu a nepodporovaném atributu do výpisu.
     * Výpis pak vrací jako string.
     *
     * @return string Výpis
     */
    private function dumpPDOParameters() {
        //TODO: pro PDO::PARAM_ v options

        // všechny PDO ATTR atributy
        $attributeNames = array(
            "ATTR_AUTOCOMMIT", "ATTR_PREFETCH", "ATTR_TIMEOUT", "ATTR_ERRMODE", "ATTR_SERVER_VERSION", "ATTR_CLIENT_VERSION", "ATTR_SERVER_INFO", 
            "ATTR_CONNECTION_STATUS", "ATTR_CASE", "ATTR_CURSOR_NAME", "ATTR_DRIVER_NAME", "ATTR_ORACLE_NULLS", "ATTR_PERSISTENT", "ATTR_STATEMENT_CLASS", 
            "ATTR_FETCH_CATALOG_NAMES", "ATTR_FETCH_TABLE_NAMES", "ATTR_STRINGIFY_FETCHES", "ATTR_MAX_COLUMN_LEN", "ATTR_DEFAULT_FETCH_MODE", 
            "ATTR_EMULATE_PREPARES", "ATTR_DEFAULT_STR_PARAM"
        );

        foreach ($attributeNames as $attributeName) {
            $dump[$attributeName] = $this->dumpPDOParameter($attributeName);
        }
        return var_export($dump, TRUE);
    }
    
    private function dumpPDOParameter($attributeName) {    
        try {
                $attributeConstant = constant("\PDO::$attributeName");
                $attributeValue = $this->connection->getAttribute($attributeConstant);
                $dump = "PDO::$attributeName: atribut (konstanta $attributeConstant) má hodnotu ".$attributeValue;
        } catch (PDOException $pdoex) {
            if (strpos($pdoex->getMessage(), self::UNSUPPORTED_ATTRIBUTE_MESSAGE) !== FALSE) {
                $dump = "Použitý PHP interpret neakceptuje atribut PDO::$attributeName";
            } else {
                throw $pdoex;
            }
        }
        return $dump;
    }

    /**
     * Bezpečnostní exception handler obsluhuje pouze výjimky vyhozené v konstruktoru handleru - tedy výjimky při instancování PDO.
     *
     * Nezachycená výjimka PDO vede obvykle k výpisu výjimky tak, že výpis vidí uživatel. Tento výpis obvykle obsahuje údaje o připojení.
     * Zobrazování takového výpisu je zřejmé bezpečnostní riziko.
     *
     * Nastavení obsluhy chyb PHP na vyhazování chyb místo výjimek nijak neovliní chování konstruktoru PDO - ten i nadále vyhazuje výjimky.
     * Proto tato třída přidává jako bezpečnostní opatření svůj vlastní exception_handler, který zachycuje výjimky všech typů a hlásí
     * jen základní hlášení bez podrobnách informací. Tento exception_handler musí být volán v konstruktoru této třídy před instancováním PDO,
     * po instancování PDO je nahrazen zpět předtím nastaveným exception handlerem.
     *
     * @param type $exception
     */
    public static function safeExceptionHandler(Throwable $exception) {
        try {
            $str2 = '';
            $i = 0;
            $traceFrames = $exception->getTrace();
            if (!\is_array($traceFrames)) {
                $traceFrames = [];
            }
            foreach ($traceFrames as $trace) {
                if (!\is_array($trace)) {
                    continue;
                }
                // args may be missing/null (e.g. zend.exception_ignore_args=1) — never pass null to array_map
                $args = $trace['args'] ?? [];
                if (!\is_array($args)) {
                    $args = [];
                }

                // pro výpis argumentů používá metodu self::varPrint() - volá array_map na všechny argumenty s metodou self::varPrint() jako mapovací funkcí
                @$str2 .= '#'.$i.' '.($trace['file'] ?? '').', line '.($trace['line'] ?? '').': '.($trace['class'] ?? '').($trace['type'] ?? '').($trace['function'] ?? '')
                     .'('.\implode(',', array_map('self::varPrint', $args)).')'.\PHP_EOL;
                $i++;
                // pokud jsou parametry handleru injektovány z kontejneru, pak výpis proměnných nad úroveň #1 vypisuje obsah kontejneru - log je obrovský
                if ($i>3) {
                    break;       #0 je PDO exception, #1 je Handler exception - to stačí
                }
            }

            if (self::$safeExceptionHandlerLogger) {
                self::$safeExceptionHandlerLogger->critical('Chyba při instancování db handleru. '.$exception->getMessage().\PHP_EOL.\PHP_EOL.'Trace string:'.\PHP_EOL.$exception->getTraceAsString().\PHP_EOL.$str2);
            }
        } catch (Throwable $ignored) {
            // Message formatting / logging must never crash the exception handler.
        }

        // Output the exception details
        throw new \UnexpectedValueException(' Problém s připojením k databázi - chyba při instancování Handleru. Info v logu. Kontaktujte správce systému.', 0, $exception);//. $exception->getMessage()); //????? getMessage
    }

######## metody HandlerInterface ######################################################

    public function setLogger(?LoggerInterface $logger): void {
        $this->logger = $logger;
    }
    
    public function getLogger(): ?LoggerInterface {
        return $this->logger;
    }
    
    /**
     * Metoda getInstanceInfo
     *
     * {@inheritdoc}
     *
     * @return string
     */
    #[\Override]
    public function getInstanceInfo() {
        return "Handler $this->dbName ($this->handlerNumber)";
    }

    /**
     * {@inheritdoc}
     *
     * @return string
     */
    #[\Override]
    public function getSchemaName(): string {
        return $this->dbName;
    }

    /**
     * {@inheritdoc}
     *
     * @return string
     */

    private static function varPrint($param) {
        $pr = [];
        if (!\is_iterable($param)) {
            $pr[] = static::renderValueAsInfo($param);
            return print_r($pr, TRUE);
        }
        foreach ($param as $var) {
            $pr[] = static::renderValueAsInfo($var);
        }
        return print_r($pr, TRUE);
    }

    private static function renderValueAsInfo($var) {
        $vartype = gettype($var);
        switch ($vartype) {
            case "boolean":
                $rendered = $vartype." ".($var ? "TRUE" : "FALSE");
                break;
            case "integer":
            case "double":    // (for historical reasons "double" is returned in case of a float, and not simply
            case "float":
                $rendered = $vartype." ".$var;
                break;
            case "string":
                $rendered = $vartype." ". strlen($var)." bytes" . (strlen($var)>100 ? ": \"".substr($var, 0, 97)."... (shortened)\"" : $var);
                break;
            case "array":
                $rendered = $vartype." ".count($var)." elements";
                break;
            case "object":
                $rendered = $vartype." ". get_class($var);
                break;
            case "resource":
            case "resource (closed)":  // as of PHP 7.2.0
                $rendered = $vartype;
                break;
            case "NULL":
            case "unknown type":
                $rendered = $vartype;
                break;

        }

        return $rendered;
    }

######### WRAPPER METODY PDO  #######################################################################

    public function inTransaction() {
        if ($this->logger) {
                $this->logger->debug($this->getInstanceInfo().' inTransaction()');
        }
        $ret = $this->connection->inTransaction();
        return $ret;
    }
    
    public function getAttribute(int $attribute): mixed{
        $value = $this->connection->getAttribute($attribute);
        if ($this->logger) {
                $this->logger->debug($this->getInstanceInfo().' beginTransaction()');
        }
        return $value;
    }
    
    public function setAttribute(int $attribute, mixed $value): bool {
        $succ = $this->connection->setAttribute($attribute, $value);
        if (!$succ) {
            $dump = $this->dumpPDOParameter($attribute);
            if ($this->logger) {
                $this->logger->alert($this->getInstanceInfo().' Selhalo nastavení hodnoty atributu handleru (PDO): {key} na hodnotu {value}', array('key'=>$key, 'value'=>print_r($dump, TRUE)));
            }
            throw new \RuntimeException($this->getInstanceInfo().' Selhalo nastavení atributu '.$key.'. '.$dump);
        }
        return $succ;        
    }
    
    public function errorInfo(): array {
        return $this->connection->errorInfo();
    }

    public function beginTransaction(): bool {
        if ($this->logger) {
                $this->logger->debug($this->getInstanceInfo().' beginTransaction()');
        }
        $ret = $this->connection->beginTransaction();
        return $ret;
    }
    
    public function lastInsertId(?string $name = null): string|false {
        $ret = $this->connection->lastInsertId($name);
        if ($this->logger) {
            $this->logger->debug($this->getInstanceInfo().' lastInsertId({name})', ['name'=>$name ?? 'null']);
        }
        return $ret;
    }
    
    public function commit(): bool {
        if ($this->logger) {
                $this->logger->debug($this->getInstanceInfo().' commit()');
        }
        $ret = $this->connection->commit();
        return $ret;
    }

    public function exec($query): int|false {
        if ($this->logger) {
                $this->logger->debug($this->getInstanceInfo().' exec({sqlStatement})',
                    ['sqlStatement'=>$query]);        }
        $ret = $this->connection->exec($query);
        return $ret;
    }

    public function rollBack(): bool {
        if ($this->logger) {
                $this->logger->debug($this->getInstanceInfo().' rollBack()');
        }
        $ret = $this->connection->rollBack();
        return $ret;
    }


    /**
     * {@inheritDoc}
     * Pokud má handler nastaven logger (metodou setLogger()), je tento logger nastaven jako logger i vytvořenémmu objektu Statement. Statement objekt "zdědí" logger z Handleru.
     *
     * @param string $sqlStatement SQL příkaz s případnými pojmenovanými nebo otazníkem značenými paramatery (SQL template)
     * @param type $driver_options
     * @return StatementInterface
     */
    public function prepare($sqlStatement, $driver_options = array()): \PDOStatement|false {
        //TODO: Svoboda
//        a - nutno zařídit, aby handler i statement byly vždy v režimu vyhazování výjimek
//        b - zabalit prepare i query do try-catch bloku, odchytit PDOException a logovat něco jako:
//            - ?? podle kódu chyb volit log warning nebo error
//        c - vyhazovat vlastní výjimku
//        pro handler:
//            $einfo = $this->dbHandler->errorInfo();
//            throw new HandlerFailureException($einfo[2].PHP_EOL.". Nevznikl PDO statement z sql příkazu: $sql", $einfo[1]);
//        pro statement:
//            $einfo = $statement->errorInfo();
//            throw new StatementFailureException($einfo[2].PHP_EOL.". Nevykonal se PDO statement z sql příkazu: $sql", $einfo[1]);


        try {
            /* @var $prepStatement StatementInterface */
            $prepStatement = $this->connection->prepare($sqlStatement, $driver_options);
        } catch (\PDOException $pdoException) {
            if ($this->logger) {
                $this->logger->error($this->getInstanceInfo().' selhal prepare({sqlStatement}), nebyl vytvořen statement objekt.',
                        ['sqlStatement'=>$sqlStatement]);
                $message = " Metoda {method} selhala. Vyhozena výjimka \PDOException: {exc}.";
                $this->logger->error($message, ['method'=>__METHOD__, 'exc'=>$pdoException->getMessage()]);
            }
            $einfo = $this->connection->errorInfo();
//            throw new HandlerFailureException($einfo[2].PHP_EOL.". Nevznikl PDO statement z sql příkazu: $sql", $einfo[1]);
            throw new Exception\PrepareException($einfo[2]." Metoda ".__METHOD__." selhala.", 0, $pdoException);
        } finally {
            if ($this->logger) {
                if (isset($prepStatement)) {
                    if ($prepStatement instanceof StatementInterface) {   // typ $prepStatement je dán nastavením atributů -> nemusí to být StatementInterface, ten je nastavován AttributeProviderDefault
                        $replace = ['sqlStatement'=>$sqlStatement, 'driver_options'=>$driver_options, 'statementInfo'=>$prepStatement->getInstanceInfo()];
                    } else {
                        $replace = ['sqlStatement'=>$sqlStatement, 'driver_options'=>$driver_options, 'statementInfo'=> get_class($prepStatement)];
                    }
                    $this->logger->debug($this->getInstanceInfo().': prepare({sqlStatement}, {driver_options}). Vytvořen {statementInfo}.',
                        $replace);

                    // !!! pokud má handler nastaven logger, Statement objekt ho "zdědí"
                    if ($prepStatement instanceof LoggerAwareInterface) {
                        $prepStatement->setLogger($this->logger);
                    }
                }
            }

        }
        return $prepStatement;
    }

    /**
     * {@inheritDoc}
     * Pokud má handler nastaven logger (metodou setLogger()), je tento logger nastaven jako logger i vytvořenémmu objektu Statement. Statement objekt "zdědí" logger z Handleru.
     *
     * @param string $query
     * @return type
     */
    public function query(string $query='', ?int $fetchMode = null): \PDOStatement|false {
        if ($this->logger) {
                $this->logger->debug($this->getInstanceInfo()." query $query");
        }        
        /* @var $statement StatementInterface */
        $statement =  $this->connection->query($query, $fetchMode);
        if ($statement) {
            $message = $this->getInstanceInfo().' query({sqlStatement}). Vytvořen {statementInfo}. {fetchMode}';
            $replace = ["fetchMode"=>"Nastaven default fetch mode $fetchMode."];
            if (isset($fetchMode)) {
                $replace +=[];
            }
            if ($statement instanceof StatementInterface) {   // typ $prepStatement je dán nastavením atributů -> nemusí to být StatementInterface, ten je nastavován AttributeProviderDefault
                $replace += ['sqlStatement'=>$query, 'statementInfo'=>$statement->getInstanceInfo()];
            } else {
                $replace += ['sqlStatement'=>$query, 'statementInfo'=> get_class($statement)];
            }
            if ($this->logger) {
                $this->logger->debug($message, $replace);
                  // !!! pokud má handler nasteven logger, Statement objekt ho "zdědí"
                if ($statement instanceof LoggerAwareInterface) {
                    $statement->setLogger($this->logger);
                }
            }
        } else {
            if ($this->logger) {
                $this->logger->warning($this->getInstanceInfo().' selhal query({sqlStatement}), nebyl vytcořen statement objekt.',
                    ['sqlStatement'=>$query]);
            }
        }
        return $statement;
    }

    ###############  METODY PRO DEBUG  ######################


    #[\Override]
    public function getDatabaseHandlerErrorInfo(): string {
        return var_export($this->connection->errorInfo(), TRUE);
    }

}
