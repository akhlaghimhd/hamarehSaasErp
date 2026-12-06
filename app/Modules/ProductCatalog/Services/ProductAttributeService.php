<?php

namespace App\Modules\ProductCatalog\Services;

/**
 * ProductCatalog W1 — attributes, values, template matrix, variant generation.
 * Implementation split across BodyA (CRUD/matrix), BodyB (generateVariants), BodyC (delete/update).
 */
class ProductAttributeService
{
    use ProductAttributeServiceBodyA;
    use ProductAttributeServiceBodyB;
    use ProductAttributeServiceBodyC;
}
