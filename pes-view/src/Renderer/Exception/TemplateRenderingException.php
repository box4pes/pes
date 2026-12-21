<?php

/*
 * To change this license header, choose License Headers in Project Properties.
 * To change this template file, choose Tools | Templates
 * and open the template in the editor.
 */

namespace Pes\View\Renderer\Exception;

/**
 * Výjimka při vykonávání PHP kódu šablony. Nese cestu šablony a lokus (soubor:řádek)
 * odvozený z původní Throwable; původní výjimka zůstává v getPrevious().
 *
 * @author pes2704
 */
class TemplateRenderingException extends \RuntimeException implements RendererExceptionInterface {

    private string $templatePath;

    private ?string $locusFile;

    private ?int $locusLine;

    public function __construct(
        string $message = '',
        int $code = 0,
        ?\Throwable $previous = null,
        string $templatePath = '',
        ?string $locusFile = null,
        ?int $locusLine = null
    ) {
        parent::__construct($message, $code, $previous);
        $this->templatePath = $templatePath;
        $this->locusFile = $locusFile;
        $this->locusLine = $locusLine;
    }

    public function getTemplatePath(): string {
        return $this->templatePath;
    }

    public function getLocusFile(): ?string {
        return $this->locusFile;
    }

    public function getLocusLine(): ?int {
        return $this->locusLine;
    }
}
