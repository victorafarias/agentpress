<?php

declare(strict_types=1);

namespace AgentPress\Tests\Unit;

use AgentPress\I18n\Translator;
use AgentPress\Kernel\Version;
use AgentPress\Plugins\Contract;
use AgentPress\Plugins\Manifest;
use AgentPress\Plugins\Reference;
use AgentPress\Support\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** O que a API de plugins já prometeu continua valendo, e a documentação sai do código. */
final class ContractTest extends TestCase
{
    private const DOCS = __DIR__ . '/../../docs';
    private const HOW = 'Rode: php tools/gerar-api.php';

    public function testNothingPromisedWasBroken(): void
    {
        $now = Json::map(json_encode(Contract::describe(), JSON_THROW_ON_ERROR));
        $files = glob(self::DOCS . '/contratos/plugin-api-*.json') ?: [];
        self::assertContains('plugin-api-' . Version::PLUGIN_API . '.json', array_map(basename(...), $files), self::HOW);
        foreach ($files as $f) {
            $old = Json::map((string) file_get_contents($f));
            if (Manifest::compatible((string) $old['api'])) {
                self::assertSame([], Contract::breaks($old, $now), basename($f));
            }
            if ($old['api'] === Version::PLUGIN_API) {
                self::assertEquals($old, $now, 'A API ganhou algo: aumente o segundo número de Version::PLUGIN_API. ' . self::HOW);
            }
        }
    }

    public function testDocumentationComesFromTheCode(): void
    {
        $t = new Translator(__DIR__ . '/../../core/lang');
        foreach (['en', 'pt-BR'] as $l) {
            $text = (new Reference($t))->markdown($l);
            self::assertDoesNotMatchRegularExpression('/\bapi\.(?!ex[ae]mpl)[A-Za-z]+/', $text, 'falta texto em api.php');
            self::assertStringEqualsFile(self::DOCS . "/manual/$l/agentes/plugin-api.md", $text, self::HOW);
        }
    }

    /** @param \Closure(array<string, mixed>): array<string, mixed> $change */
    #[DataProvider('changes')]
    public function testDetectsWhatBreaksAndWhatDoesNot(\Closure $change, bool $breaks): void
    {
        $old = Json::map(json_encode(Contract::describe(), JSON_THROW_ON_ERROR));
        self::assertSame($breaks, Contract::breaks($old, $change($old)) !== []);
    }

    /** @return iterable<string, array{\Closure, bool}> */
    public static function changes(): iterable
    {
        $set = static fn (string $path, mixed $value): \Closure => static function (array $c) use ($path, $value): array {
            $at = &$c;
            foreach (explode('/', $path) as $k) {
                $at = &$at[$k];
            }
            $at = $value;

            return $c;
        };
        $unset = static fn (string $path, string $key): \Closure => static function (array $c) use ($path, $key): array {
            $at = &$c;
            foreach (explode('/', $path) as $k) {
                $at = &$at[$k];
            }
            unset($at[$key]);

            return $c;
        };
        yield 'nada' => [static fn (array $c): array => $c, false];
        yield 'classe retirada' => [$unset('classes', 'Mail'), true];
        yield 'método retirado' => [$unset('classes/Database', 'rows()'), true];
        yield 'propriedade retirada' => [$unset('classes/Site', '$db'), true];
        yield 'parâmetro com outro nome' => [$set('classes/Mail/send()/params/0/name', 'address'), true];
        yield 'parâmetro com outro tipo' => [$set('classes/Mail/send()/params/0/type', 'array'), true];
        yield 'valor padrão diferente' => [$set('classes/Http/get()/params/2/default', 3), true];
        yield 'devolve outro tipo' => [$set('classes/Mail/send()/returns', 'int'), true];
        yield 'parâmetro novo obrigatório' => [$set('classes/Mail/owner()/params/3', ['name' => 'x', 'type' => 'string']), true];
        yield 'parâmetro novo opcional' => [$set('classes/Mail/owner()/params/3', ['name' => 'x', 'type' => 'string', 'default' => '']), false];
        yield 'método novo' => [$set('classes/Mail/html()', ['static' => false, 'params' => [], 'returns' => 'void']), false];
        yield 'método novo na interface do plugin' => [$set('classes/Plugin/off()', ['static' => false, 'params' => [], 'returns' => 'void']), true];
        yield 'aviso novo' => [$set('classes/Events/ALL/constant/9', 'order.paid'), false];
        yield 'aviso com outro nome' => [$set('classes/Events/FORM_SUBMITTED/constant', 'form.sent'), true];
        yield 'campo do manifesto retirado' => [$unset('manifest/properties', 'tables'), true];
        yield 'campo novo opcional' => [$set('manifest/properties/icon', ['type' => 'string']), false];
        yield 'campo novo obrigatório' => [$set('manifest/required/9', 'icon'), true];
        yield 'limite menor' => [$set('manifest/properties/name/maxLength', 10), true];
        yield 'limite maior' => [$set('manifest/properties/name/maxLength', 500), false];
        yield 'tipo de configuração retirado' => [$set('manifest/properties/settings/items/properties/type/enum', ['text']), true];
    }
}
