<?php

namespace App\Modules\ProductCatalog\Services;

class ProductCatalogService
{
    use VariantAttributeSupport;
    use ProductCatalogServiceBody;
    use ProductCatalogTemplateSoftDelete;
    use ProductCatalogServiceG03;
}
