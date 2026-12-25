<?php

/**
 * Penyedia AI tiruan untuk pengujian. Tidak menghubungi internet dan tidak memakai biaya.
 * Jawabannya diatur lewat option rl_uji_ai, dan pertanyaan terakhir dicatat di option rl_uji_ai_kiriman.
 *
 * Dipakai tests/uji-asisten.php. Untuk mencoba tampilannya di situs uji, salin ke wp-content/mu-plugins/. Jangan dipasang di situs sungguhan.
 */

namespace RuangLulus\Tests;

use WordPress\AiClient\AiClient;
use WordPress\AiClient\Messages\DTO\MessagePart;
use WordPress\AiClient\Messages\DTO\ModelMessage;
use WordPress\AiClient\Providers\AbstractProvider;
use WordPress\AiClient\Providers\Contracts\ModelMetadataDirectoryInterface;
use WordPress\AiClient\Providers\Contracts\ProviderAvailabilityInterface;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Http\DTO\ApiKeyRequestAuthentication;
use WordPress\AiClient\Providers\Http\Enums\RequestAuthenticationMethod;
use WordPress\AiClient\Providers\Http\Exception\NetworkException;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\Models\TextGeneration\Contracts\TextGenerationModelInterface;
use WordPress\AiClient\Results\DTO\Candidate;
use WordPress\AiClient\Results\DTO\GenerativeAiResult;
use WordPress\AiClient\Results\DTO\TokenUsage;
use WordPress\AiClient\Results\Enums\FinishReasonEnum;

defined('ABSPATH') || exit;

final class FakeModel implements ModelInterface, TextGenerationModelInterface
{
    private ModelConfig $config;

    public function __construct(private ModelMetadata $model, private ProviderMetadata $provider)
    {
        $this->config = new ModelConfig();
    }

    public function metadata(): ModelMetadata
    {
        return $this->model;
    }

    public function providerMetadata(): ProviderMetadata
    {
        return $this->provider;
    }

    public function setConfig(ModelConfig $config): void
    {
        $this->config = $config;
    }

    public function getConfig(): ModelConfig
    {
        return $this->config;
    }

    public function generateTextResult(array $prompt): GenerativeAiResult
    {
        $reply = (array) get_option('rl_uji_ai', []) + ['text' => "Mulai dari **gagasan utamanya**.\n- Langkah satu\n- Langkah dua", 'reason' => FinishReasonEnum::STOP, 'broken' => false];
        update_option('rl_uji_ai_kiriman', [
            'count' => (int) (get_option('rl_uji_ai_kiriman')['count'] ?? 0) + 1,
            'system' => $this->config->getSystemInstruction(),
            'prompt' => $prompt[0]->getParts()[0]->getText(),
            'max' => $this->config->getMaxTokens(),
        ], false);
        $reply['broken'] && throw new NetworkException('Sambungan putus');

        return new GenerativeAiResult(
            'uji',
            [new Candidate(new ModelMessage([new MessagePart($reply['text'])]), FinishReasonEnum::from($reply['reason']))],
            // 1000 masuk, 200 terlihat, 300 untuk berpikir.
            new TokenUsage(1000, 200, 1500),
            $this->provider,
            $this->model,
        );
    }
}

final class FakeProvider extends AbstractProvider
{
    protected static function createModel(ModelMetadata $modelMetadata, ProviderMetadata $providerMetadata): ModelInterface
    {
        return new FakeModel($modelMetadata, $providerMetadata);
    }

    protected static function createProviderMetadata(): ProviderMetadata
    {
        return new ProviderMetadata('tiruan', 'Penyedia tiruan', ProviderTypeEnum::cloud(), null, RequestAuthenticationMethod::apiKey());
    }

    protected static function createProviderAvailability(): ProviderAvailabilityInterface
    {
        return new class implements ProviderAvailabilityInterface {
            public function isConfigured(): bool
            {
                return true;
            }
        };
    }

    protected static function createModelMetadataDirectory(): ModelMetadataDirectoryInterface
    {
        return new class implements ModelMetadataDirectoryInterface {
            public function listModelMetadata(): array
            {
                return [$this->getModelMetadata('model-uji')];
            }

            public function hasModelMetadata(string $modelId): bool
            {
                return $modelId === 'model-uji';
            }

            public function getModelMetadata(string $modelId): ModelMetadata
            {
                $this->hasModelMetadata($modelId) || throw new \InvalidArgumentException("Model {$modelId} tidak ada");

                return new ModelMetadata($modelId, 'Model uji', [CapabilityEnum::textGeneration()], []);
            }
        };
    }
}

$register = static function (): void {
    $registry = AiClient::defaultRegistry();
    $registry->registerProvider(FakeProvider::class);
    $registry->setProviderRequestAuthentication('tiruan', new ApiKeyRequestAuthentication('kunci-tiruan'));
};
did_action('init') ? $register() : add_action('init', $register, 1);
