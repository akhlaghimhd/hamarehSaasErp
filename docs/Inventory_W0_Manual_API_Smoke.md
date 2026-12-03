# Inventory W0 — Manual API Smoke

Prerequisites: migrate + `InventoryPermissionSeeder` + role has `inventory.*` permissions.

Headers on every call:

```
Authorization: Bearer {token}
X-Tenant-ID: {tenant_uuid}
Accept: application/json
```

1. `POST /api/v1/inventory/warehouses`
```json
{ "company_id": "{company_uuid}", "code": "WH-01", "name": "Central" }
```

2. `POST /api/v1/inventory/warehouses/{warehouse_id}/locations`
```json
{ "code": "A-01", "name": "Bin A", "location_type": 1 }
```

3. `POST /api/v1/inventory/movements` (adjust +25)
```json
{
  "company_id": "{company_uuid}",
  "movement_type": 4,
  "lines": [{
    "product_variant_id": "{variant_uuid}",
    "qty": 25,
    "to_warehouse_id": "{warehouse_id}",
    "to_location_id": "{location_id}"
  }]
}
```

4. `GET /api/v1/inventory/stock-balances?warehouse_id={warehouse_id}`

Movement types: 1 receipt, 2 issue, 3 transfer, 4 adjust.
