<?php

namespace App\Modules\ProductCatalog\Jobs;

use App\Base\Context\TenantContext;
use App\Modules\ProductCatalog\Services\ProductAttributeService;
use App\Modules\ProductCatalog\Support\OutboxPublisher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * PC-DEBT-B03 — async / chunked variant generation for large matrices.
 */
class GenerateVariantsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    /**
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        public string $tenantId,
        public string $templateId,
        public array $options = [],
        public ?string $requestedBy = null,
    ) {}

    public function handle(ProductAttributeService $attributeService): void
    {
        TenantContext::getInstance()->setTenantId($this->tenantId);
        app()->instance('current_tenant_id', $this->tenantId);

        try {
            $result = $attributeService->generateVariants($this->templateId, $this->options);

            OutboxPublisher::publish(
                $this->tenantId,
                'product_template',
                $this->templateId,
                'product_catalog.variants.generated.v1',
                [
                    'product_template_id' => $this->templateId,
                    'created' => $result['created'] ?? 0,
                    'skipped' => $result['skipped'] ?? 0,
                    'async' => true,
                    'requested_by' => $this->requestedBy,
                    'options' => [
                        'offset' => $this->options['offset'] ?? 0,
                        'limit' => $this->options['limit'] ?? null,
                        'max_combos' => $this->options['max_combos'] ?? null,
                    ],
                ]
            );
        } catch (\Throwable $e) {
            Log::error('GenerateVariantsJob failed', [
                'tenant_id' => $this->tenantId,
                'template_id' => $this->templateId,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }
}
