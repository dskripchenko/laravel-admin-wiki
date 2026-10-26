<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Content;

use Dskripchenko\LaravelAdminWiki\Enums\PageKind;
use Dskripchenko\LaravelAdminWiki\Exceptions\InvalidContent;

/**
 * Checks a page body before it is stored.
 *
 * An OpenAPI page must parse and carry an `openapi` or `swagger` key at the
 * top. JSON is parsed fully. YAML is parsed with symfony/yaml when the
 * application has it; otherwise only a structural check runs (no tab
 * indentation, a top-level `openapi:`/`swagger:` key with a value), since
 * the pack keeps no YAML parser of its own.
 */
class ContentValidator
{
    public function __construct(
        private readonly int $maxBody = 1048576,
        private readonly bool $useSymfonyYaml = true,
    ) {}

    /**
     * @throws InvalidContent
     */
    public function validate(PageKind $kind, string $body): void
    {
        if (strlen($body) > $this->maxBody) {
            throw new InvalidContent('Текст страницы больше :max байт', ['max' => $this->maxBody]);
        }
        if (! mb_check_encoding($body, 'UTF-8')) {
            throw new InvalidContent('Текст страницы не в UTF-8');
        }
        if ($kind === PageKind::OpenApi) {
            $this->openApi($body);
        }
    }

    private function openApi(string $body): void
    {
        $text = trim($body);
        if ($text === '') {
            throw new InvalidContent('Спецификация OpenAPI пуста');
        }
        if ($text[0] === '{') {
            try {
                $document = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException $e) {
                throw new InvalidContent('Спецификация не разбирается как JSON: :error', ['error' => $e->getMessage()], $e);
            }
            $this->assertRoot($document);

            return;
        }

        if ($this->useSymfonyYaml && class_exists(\Symfony\Component\Yaml\Yaml::class)) {
            try {
                $document = \Symfony\Component\Yaml\Yaml::parse($text);
            } catch (\Throwable $e) {
                throw new InvalidContent('Спецификация не разбирается как YAML: :error', ['error' => $e->getMessage()], $e);
            }
            $this->assertRoot($document);

            return;
        }

        $this->yamlStructure($text);
    }

    private function assertRoot(mixed $document): void
    {
        if (! is_array($document) || array_is_list($document)) {
            throw new InvalidContent('Спецификация OpenAPI должна быть объектом');
        }
        $version = $document['openapi'] ?? $document['swagger'] ?? null;
        if (! is_string($version) && ! is_int($version) && ! is_float($version)) {
            throw new InvalidContent('В спецификации нет ключа openapi или swagger');
        }
    }

    private function yamlStructure(string $text): void
    {
        $root = false;
        foreach (explode("\n", str_replace("\r\n", "\n", $text)) as $number => $line) {
            if (preg_match('/^ *\t/', $line) === 1) {
                throw new InvalidContent('YAML: табуляция в отступе, строка :line', ['line' => $number + 1]);
            }
            if (preg_match('/^(openapi|swagger)\s*:\s*["\']?[0-9]/', $line) === 1) {
                $root = true;
            }
        }
        if (! $root) {
            throw new InvalidContent('В спецификации нет ключа openapi или swagger');
        }
    }
}
