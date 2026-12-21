<?php

namespace Pes\View\Renderer;

use PHPUnit\Framework\TestCase;
use Pes\View\Renderer\Exception\TemplateRenderingException;
use Pes\View\Template\PhpTemplate;
use Pes\View\View;

/**
 * Ověří, že výjimka ze šablony nese lokus (soubor:řádek) šablony, ne catch site v rendereru.
 */
class PhpTemplateRendererTemplateErrorLocusTest extends TestCase {

    private string $tempDir;

    protected function setUp(): void {
        $this->tempDir = sys_get_temp_dir() . '/pes-view-tpl-' . uniqid('', true);
        mkdir($this->tempDir, 0777, true);
    }

    protected function tearDown(): void {
        foreach (glob($this->tempDir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->tempDir);
    }

    public function testRenderWrapsTemplateExceptionWithLocus(): void {
        $templatePath = $this->tempDir . '/throws.php';
        // Line numbers matter: boom must land on line 5 of this file.
        $php = "<?php\n\n\n\nthrow new \\RuntimeException('boom-in-template');\n";
        file_put_contents($templatePath, $php);

        $renderer = new PhpTemplateRenderer();
        $renderer->setTemplate(new PhpTemplate($templatePath));

        try {
            $renderer->render([]);
            $this->fail('Expected TemplateRenderingException');
        } catch (TemplateRenderingException $ex) {
            $this->assertInstanceOf(\RuntimeException::class, $ex->getPrevious());
            $this->assertSame('boom-in-template', $ex->getPrevious()->getMessage());
            $this->assertStringContainsString($templatePath, $ex->getMessage());
            $this->assertStringContainsString('RuntimeException', $ex->getMessage());
            $this->assertStringContainsString('boom-in-template', $ex->getMessage());
            $this->assertMatchesRegularExpression('/:5\b/', $ex->getMessage());
            $this->assertSame($templatePath, $ex->getTemplatePath());
            $this->assertSame(5, $ex->getLocusLine());
            $this->assertTrue(
                realpath((string) $ex->getLocusFile()) === realpath($templatePath)
                || $ex->getLocusFile() === $templatePath
            );
            $this->assertStringContainsString('PhpTemplateRenderer.php', $ex->getFile());
        }
    }

    public function testNestedInsertDoesNotDoubleWrap(): void {
        $innerPath = $this->tempDir . '/inner.php';
        $outerPath = $this->tempDir . '/outer.php';
        file_put_contents($innerPath, "<?php\n\n\n\nthrow new \\RuntimeException('inner-boom');\n");
        file_put_contents(
            $outerPath,
            '<?php echo $this->insert(' . var_export($innerPath, true) . ');'
        );

        $renderer = new PhpTemplateRenderer();
        $renderer->setTemplate(new PhpTemplate($outerPath));

        try {
            $renderer->render([]);
            $this->fail('Expected TemplateRenderingException');
        } catch (TemplateRenderingException $ex) {
            $this->assertInstanceOf(\RuntimeException::class, $ex->getPrevious());
            $this->assertNotInstanceOf(TemplateRenderingException::class, $ex->getPrevious());
            $this->assertSame('inner-boom', $ex->getPrevious()->getMessage());
            $this->assertSame($innerPath, $ex->getTemplatePath());
            $this->assertSame(5, $ex->getLocusLine());
        }
    }

    public function testViewToStringReportLocationPrefersTemplateLocus(): void {
        $templatePath = $this->tempDir . '/view-throws.php';
        file_put_contents($templatePath, "<?php\n\n\n\nthrow new \\RuntimeException('view-boom');\n");

        $view = new View();
        $view->setTemplate(new PhpTemplate($templatePath));
        $view->setRenderer(new PhpTemplateRenderer());

        $reported = null;
        set_error_handler(function ($errno, $errstr) use (&$reported) {
            if ($errno === E_USER_ERROR) {
                $reported = $errstr;
                return true;
            }
            return false;
        });

        try {
            $this->assertSame('', (string) $view);
        } finally {
            restore_error_handler();
        }

        $this->assertNotNull($reported);
        $this->assertStringContainsString('Exception in: ', $reported);
        $this->assertStringContainsString($templatePath, $reported);
        $this->assertMatchesRegularExpression('/on line: 5\b/', $reported);
        $this->assertStringNotContainsString('PhpTemplateRenderer.php on line:', $reported);
    }
}
