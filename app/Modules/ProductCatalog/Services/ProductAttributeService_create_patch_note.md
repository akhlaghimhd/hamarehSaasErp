# Apply in ProductAttributeService::createAttribute

When creating attributes, resolve usage_kind / is_variant together:

```php
$usage = $data['usage_kind'] ?? null;
$isVariant = array_key_exists('is_variant', $data)
    ? (bool) $data['is_variant']
    : ($usage !== 'spec');
if ($usage === null) {
    $usage = $isVariant ? 'axis' : 'spec';
}
```

Persist both `usage_kind` and `is_variant` when columns exist.
