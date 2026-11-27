<?php
declare(strict_types=1);

namespace PerfWatch\Meta\Model;

/**
 * Maps a full action name (route_controller_action, which is also the page's
 * most specific layout handle) to a short, normalised page type.
 */
class PageTypeResolver
{
    /** @var array<string, string> */
    private array $exactMap;

    /** @var array<string, string> prefix => type, longest prefix first */
    private array $prefixMap;

    /**
     * @param string[] $exactMap full action name => page type, from di.xml
     * @param string[] $prefixMap action name prefix => page type, from di.xml
     */
    public function __construct(array $exactMap = [], array $prefixMap = [])
    {
        $this->exactMap = array_change_key_case(array_filter($exactMap, 'is_string'), CASE_LOWER);
        $prefixMap = array_change_key_case(array_filter($prefixMap, 'is_string'), CASE_LOWER);
        uksort($prefixMap, static fn ($a, $b) => strlen((string)$b) <=> strlen((string)$a));
        $this->prefixMap = $prefixMap;
    }

    /**
     * The page type for a full action name, such as product for catalog_product_view.
     *
     * @param string $fullActionName
     * @return string
     */
    public function resolve(string $fullActionName): string
    {
        $action = strtolower(trim($fullActionName));
        if ($action === '') {
            return 'unknown';
        }

        if (isset($this->exactMap[$action])) {
            return $this->normalise($this->exactMap[$action]);
        }

        foreach ($this->prefixMap as $prefix => $type) {
            if ($prefix !== '' && str_starts_with($action, (string)$prefix)) {
                return $this->normalise($type);
            }
        }

        return $this->normalise($action);
    }

    /**
     * Lower case letters, digits, _ and -, at most 64 characters.
     *
     * @param string $type
     * @return string
     */
    private function normalise(string $type): string
    {
        $type = preg_replace('/[^a-z0-9_\-]+/', '_', strtolower(trim($type))) ?? '';
        return $type !== '' ? substr($type, 0, 64) : 'unknown';
    }
}
