<?php

namespace Pes\Http\Body;

use PHPUnit\Framework\TestCase;
use Pes\Http\Factory\BodyFactory;
use Pes\Http\Headers;
use Pes\Http\Request;
use Pes\Http\Uri;

/**
 * XML BodyParser: platné XML, suffix +xml, žádná E_DEPRECATED, XXE nelže obsah souboru.
 */
class BodyParserXmlTest extends TestCase {

    private ?string $secretFile = null;

    protected function tearDown(): void {
        if ($this->secretFile !== null && is_file($this->secretFile)) {
            @unlink($this->secretFile);
        }
        $this->secretFile = null;
    }

    public function testApplicationXmlParsesSimpleDocument(): void {
        $parsed = $this->parseBody('application/xml', '<r><a>1</a></r>');
        $this->assertInstanceOf(\SimpleXMLElement::class, $parsed);
        $this->assertSame('1', (string) $parsed->a);
    }

    public function testTextXmlParsesSimpleDocument(): void {
        $parsed = $this->parseBody('text/xml', '<r><a>1</a></r>');
        $this->assertInstanceOf(\SimpleXMLElement::class, $parsed);
        $this->assertSame('1', (string) $parsed->a);
    }

    public function testXmlStructuredSyntaxSuffixUsesXmlParser(): void {
        $parsed = $this->parseBody('application/rss+xml', '<r><a>1</a></r>');
        $this->assertInstanceOf(\SimpleXMLElement::class, $parsed);
        $this->assertSame('1', (string) $parsed->a);
    }

    public function testInvalidXmlReturnsNullWithoutDeprecation(): void {
        $parsed = $this->parseWithoutDeprecated('application/xml', 'not xml');
        $this->assertNull($parsed);
    }

    public function testValidXmlParseDoesNotEmitDeprecated(): void {
        $parsed = $this->parseWithoutDeprecated('text/xml', '<r><a>1</a></r>');
        $this->assertInstanceOf(\SimpleXMLElement::class, $parsed);
        $this->assertSame('1', (string) $parsed->a);
    }

    public function testExternalFileEntityDoesNotLeakLocalMarker(): void {
        $this->secretFile = sys_get_temp_dir() . '/pes-http-xxe-' . uniqid('', true) . '.txt';
        file_put_contents($this->secretFile, 'SECRET_MARKER_XYZ');
        $payload = '<?xml version="1.0"?><!DOCTYPE r [<!ENTITY xxe SYSTEM "file://'
            . $this->secretFile
            . '">]><r>&xxe;</r>';

        $parsed = $this->parseWithoutDeprecated('application/xml', $payload);
        $this->assertNotNull($parsed);
        $this->assertStringNotContainsString('SECRET_MARKER_XYZ', (string) $parsed);
        $this->assertStringNotContainsString('SECRET_MARKER_XYZ', $parsed->asXML() ?: '');
    }

    public function testInternalEntityStillExpands(): void {
        $parsed = $this->parseBody('application/xml', '<!DOCTYPE r [<!ENTITY hi "hello">]><r>&hi;</r>');
        $this->assertInstanceOf(\SimpleXMLElement::class, $parsed);
        $this->assertSame('hello', (string) $parsed);
    }

    private function parseWithoutDeprecated(string $contentType, string $body): mixed {
        set_error_handler(static function (int $errno, string $errstr): bool {
            if ($errno === E_DEPRECATED || $errno === E_USER_DEPRECATED) {
                throw new \ErrorException($errstr, 0, $errno);
            }
            return false;
        });
        try {
            return $this->parseBody($contentType, $body);
        } finally {
            restore_error_handler();
        }
    }

    private function parseBody(string $contentType, string $body): mixed {
        $request = new Request(
            'POST',
            new Uri('http', 'example.test', null, '/'),
            new Headers(['Content-Type' => [$contentType]]),
            [],
            [],
            (new BodyFactory())->createStream($body)
        );

        return (new BodyParser())->parse($request);
    }
}
