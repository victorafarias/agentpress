<?php

declare(strict_types=1);

namespace AgentPress\Theme;

use AgentPress\Kernel\Paths;
use AgentPress\Theme\Twig\SiteExtension;
use Twig\Environment;
use Twig\Error\Error;
use Twig\Extension\SandboxExtension;
use Twig\Loader\ArrayLoader;
use Twig\Node\Node;
use Twig\Sandbox\SecurityPolicy;
use Twig\Source;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Twig dos sites: lista fechada de recursos. O template recebe só textos, números e listas (nunca objetos),
 * não carrega outros templates e tem limite de tempo, memória e saída.
 */
final class Sandbox
{
    public const TAGS = ['if', 'for', 'set'];
    public const FILTERS = ['abs', 'capitalize', 'column', 'date', 'default', 'e', 'escape', 'first', 'join', 'keys', 'last', 'length', 'lower', 'merge', 'nl2br', 'number', 'replace', 'reverse', 'round', 'slice', 'sort', 'split', 'striptags', 'title', 'trim', 'upper', 'url_encode', 'excerpt', 'slug'];
    public const FUNCTIONS = ['cycle', 'max', 'min', 'range', 'image', 'image_url', 'rich', 'link', 'children', 'entries', 'entry', 'menu', 'icon', 'embed', 'map', 'text', 'content', 'form', 'member'];
    public const TESTS = ['defined', 'empty', 'even', 'odd', 'iterable', 'mapping', 'sequence', 'null', 'none', 'same as', 'divisible by'];
    public const MAX_SOURCE = 40_000;
    private const MAX_OUTPUT = 1_048_576;

    private ?Environment $twig = null;
    private ArrayLoader $loader;

    public function __construct(private readonly Paths $paths, private readonly TemplateFunctions $functions)
    {
        $this->loader = new ArrayLoader();
    }

    /**
     * @param array<string, mixed> $vars
     *
     * @throws TemplateError
     */
    public function render(string $source, array $vars): string
    {
        try {
            $name = $this->register($source);

            return Limits::run(function () use ($name, $vars): string {
                $out = '';
                foreach ($this->twig()->load($name)->stream($vars) as $chunk) {
                    $out .= $chunk;
                    if (strlen($out) > self::MAX_OUTPUT) {
                        throw new LimitReached('output');
                    }
                    Limits::tick();
                }

                return $out;
            });
        } catch (Error $e) {
            $p = $e->getPrevious();
            throw new TemplateError($p instanceof LimitReached ? $p->getMessage() : $e->getRawMessage(), max(0, $e->getTemplateLine()), $e);
        } catch (LimitReached $e) {
            throw new TemplateError($e->getMessage(), 0, $e);
        } catch (\Error|\ValueError|\DivisionByZeroError $e) {
            // Tipo inesperado dentro de um filtro, ou expressão aninhada demais para o PHP.
            throw new TemplateError('the template could not run: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Confere o tamanho do template como a pessoa o escreveu.
     *
     * @throws TemplateError
     */
    public static function size(string $source): void
    {
        if (strlen($source) > self::MAX_SOURCE) {
            throw new TemplateError('the template is larger than ' . intdiv(self::MAX_SOURCE, 1000) . ' KB');
        }
    }

    /**
     * Confere o template sem executar. Recebe o que já foi marcado, que é maior do que o escrito: o tamanho se confere antes.
     *
     * @throws TemplateError
     */
    public function compile(string $source): void
    {
        try {
            $this->twig()->load($this->register($source));
        } catch (Error $e) {
            throw new TemplateError($e->getRawMessage(), max(0, $e->getTemplateLine()), $e);
        } catch (\Error $e) {
            throw new TemplateError('the template is too deeply nested', 0, $e);
        }
    }

    /**
     * O template em partes, para quem quer saber o que ele lê sem executar.
     *
     * @throws TemplateError
     */
    public function tree(string $source): Node
    {
        try {
            return $this->twig()->parse($this->twig()->tokenize(new Source($source, 't')));
        } catch (Error $e) {
            throw new TemplateError($e->getRawMessage(), max(0, $e->getTemplateLine()), $e);
        } catch (\Error $e) {
            throw new TemplateError('the template is too deeply nested', 0, $e);
        }
    }

    private function register(string $source): string
    {
        // O nome é o próprio conteúdo resumido: a compilação guardada em disco nunca fica velha.
        $name = 't' . hash('sha256', $source);
        if (!$this->loader->exists($name)) {
            $this->loader->setTemplate($name, $source);
        }

        return $name;
    }

    private function twig(): Environment
    {
        if ($this->twig !== null) {
            return $this->twig;
        }
        $t = new Environment($this->loader, ['cache' => $this->paths->compiled('modelos'), 'strict_variables' => false, 'autoescape' => 'html', 'auto_reload' => false, 'use_yield' => true]);
        $policy = new SecurityPolicy(self::TAGS, self::FILTERS, [], [], self::FUNCTIONS, self::TESTS);
        $policy->setStrict(true);
        $t->addExtension(new SandboxExtension($policy, true));
        $t->addExtension(new SiteExtension());
        $html = ['is_safe' => ['html']];
        $f = $this->functions;
        foreach (['image', 'rich', 'children', 'icon', 'embed', 'map', 'content', 'form'] as $fn) {
            $t->addFunction(new TwigFunction($fn, $f->{$fn}(...), $html));
        }
        foreach (['image_url' => 'imageUrl', 'link' => 'link', 'entries' => 'entries', 'entry' => 'entry', 'menu' => 'menu', 'text' => 'text', 'member' => 'member'] as $name => $fn) {
            $t->addFunction(new TwigFunction($name, $f->{$fn}(...)));
        }
        $t->addFunction(new TwigFunction('range', Limits::range(...)));
        $t->addFilter(new TwigFilter('replace', Limits::replace(...)));
        $t->addFilter(new TwigFilter('join', Limits::join(...)));
        $t->addFilter(new TwigFilter('merge', Limits::merge(...)));
        $t->addFilter(new TwigFilter('date', $f->date(...)));
        $t->addFilter(new TwigFilter('number', $f->number(...)));
        $t->addFilter(new TwigFilter('excerpt', $f->excerpt(...)));
        $t->addFilter(new TwigFilter('slug', $f->slug(...)));

        return $this->twig = $t;
    }
}
