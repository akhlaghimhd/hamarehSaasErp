<?php

namespace App\Modules\ProductCatalog\Services;

use App\Base\Context\TenantContext;
use App\Modules\ProductCatalog\Models\ProductTemplate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * PC-DEBT-H04 — CSV import for product templates.
 * Expected headers (case-insensitive):
 * code,name,description,base_uom_code,lifecycle_status,is_stockable,is_sellable,is_purchasable,
 * is_service,is_digital,brand_name,manufacturer_name,mpn,sales_uom_code,purchase_uom_code,stock_uom_code
 */
class ProductCatalogImportService
{
    public function __construct(
        private readonly ProductCatalogService $catalog,
    ) {}

    /**
     * @return array{created: int, updated: int, skipped: int, errors: list<array{row: int, message: string}>}
     */
    public function importTemplatesCsv(UploadedFile $file, bool $updateExisting = true): array
    {
        $handle = fopen($file->getRealPath(), 'rb');
        if ($handle === false) {
            throw new \InvalidArgumentException('خواندن فایل CSV ناموفق بود.');
        }

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];

        try {
            $headerLine = fgets($handle);
            if ($headerLine === false) {
                throw new \InvalidArgumentException('فایل CSV خالی است.');
            }
            // Strip UTF-8 BOM
            $headerLine = preg_replace('/^\xEF\xBB\xBF/', '', $headerLine) ?? $headerLine;
            $headers = array_map(static function ($h) {
                return strtolower(trim((string) $h));
            }, str_getcsv($headerLine));

            if (! in_array('code', $headers, true) || ! in_array('name', $headers, true)) {
                throw new \InvalidArgumentException('ستون‌های الزامی code و name در CSV نیستند.');
            }

            $rowNum = 1;
            while (($row = fgetcsv($handle)) !== false) {
                $rowNum++;
                if ($this->rowEmpty($row)) {
                    continue;
                }
                $assoc = [];
                foreach ($headers as $i => $key) {
                    if ($key === '') {
                        continue;
                    }
                    $assoc[$key] = isset($row[$i]) ? trim((string) $row[$i]) : '';
                }

                try {
                    $payload = $this->mapRow($assoc);
                    $existing = ProductTemplate::where('code', $payload['code'])->first();
                    if ($existing) {
                        if (! $updateExisting) {
                            $skipped++;
                            continue;
                        }
                        $this->catalog->updateTemplate((string) $existing->product_template_id, $payload);
                        $updated++;
                    } else {
                        $payload['create_default_variant'] = true;
                        $payload['default_sku'] = $payload['code'];
                        $this->catalog->createTemplate($payload);
                        $created++;
                    }
                } catch (\Throwable $e) {
                    $errors[] = ['row' => $rowNum, 'message' => $e->getMessage()];
                    if (count($errors) >= 50) {
                        break;
                    }
                }
            }
        } finally {
            fclose($handle);
        }

        return compact('created', 'updated', 'skipped', 'errors');
    }

    /** @param list<string|null> $row */
    private function rowEmpty(array $row): bool
    {
        foreach ($row as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, string> $assoc
     * @return array<string, mixed>
     */
    private function mapRow(array $assoc): array
    {
        $code = $assoc['code'] ?? '';
        $name = $assoc['name'] ?? '';
        if ($code === '' || $name === '') {
            throw new \InvalidArgumentException('code و name الزامی هستند.');
        }

        $bool = static function (string $v, bool $default = true): bool {
            if ($v === '') {
                return $default;
            }
            $parsed = filter_var($v, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            return $parsed ?? $default;
        };

        $payload = [
            'code' => $code,
            'name' => $name,
            'description' => ($assoc['description'] ?? '') !== '' ? $assoc['description'] : null,
            'base_uom_code' => ProductUomCatalog::normalize($assoc['base_uom_code'] ?? 'EA'),
            'lifecycle_status' => ($assoc['lifecycle_status'] ?? '') !== '' ? (int) $assoc['lifecycle_status'] : 2,
            'is_stockable' => $bool($assoc['is_stockable'] ?? '', true),
            'is_sellable' => $bool($assoc['is_sellable'] ?? '', true),
            'is_purchasable' => $bool($assoc['is_purchasable'] ?? '', true),
            'is_service' => $bool($assoc['is_service'] ?? '', false),
            'is_digital' => $bool($assoc['is_digital'] ?? '', false),
            'brand_name' => ($assoc['brand_name'] ?? '') !== '' ? $assoc['brand_name'] : null,
            'manufacturer_name' => ($assoc['manufacturer_name'] ?? '') !== '' ? $assoc['manufacturer_name'] : null,
            'mpn' => ($assoc['mpn'] ?? '') !== '' ? $assoc['mpn'] : null,
        ];

        foreach (['sales_uom_code', 'purchase_uom_code', 'stock_uom_code'] as $uomKey) {
            if (($assoc[$uomKey] ?? '') !== '') {
                $payload[$uomKey] = ProductUomCatalog::normalize($assoc[$uomKey]);
                ProductUomCatalog::assertValid($payload[$uomKey]);
            }
        }
        ProductUomCatalog::assertValid($payload['base_uom_code']);

        return $payload;
    }
}
