# ProductCatalog W0 — Manual API smoke

After `migrate` + `ProductCatalogPermissionSeeder` and assigning permissions to a role.

Headers on every call:

```
Authorization: Bearer {sanctum_token}
X-Tenant-ID: {tenant_uuid}
Accept: application/json
Content-Type: application/json
```

## 1. Category

```http
POST /api/v1/product-catalog/categories
{ "code": "GEN", "name": "عمومی" }
```

## 2. Template + default variant

```http
POST /api/v1/product-catalog/templates
{
  "code": "SKU-BASE",
  "name": "محصول پایه",
  "product_category_id": "{from step 1}",
  "create_default_variant": true,
  "default_sku": "SKU-BASE-01",
  "lifecycle_status": 2
}
```

## 3. List

```http
GET /api/v1/product-catalog/templates
GET /api/v1/product-catalog/variants?product_template_id={template_id}
```

## Permissions

See `database/seeders/ProductCatalogPermissionSeeder.php` codes.
