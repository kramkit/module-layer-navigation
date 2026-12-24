<?php

declare(strict_types=1);

namespace KramKit\LayerNavigation\Model\FriendlyUrl;

final class Codec
{
    private array $owners = [];

    public function __construct(
        private readonly array $settings,
        private readonly array $options = [],
        private readonly array $groups = []
    ) {
        if (!$this->includesAttribute()) {
            foreach ($settings['attributes'] as $code => $_) {
                foreach ([...array_values($options[$code] ?? []), ...array_keys($groups[$code] ?? [])] as $token) {
                    $this->owners[$token] = isset($this->owners[$token]) ? false : $code;
                }
            }
        }
    }

    public function parse(string $path): ?array
    {
        if (str_starts_with($path, '//')) {
            return null;
        }
        $path = ltrim($path, '/');
        $suffix = $this->settings['suffix'];
        if (strlen($path) > 1800 || ($suffix !== '' && !str_ends_with($path, $suffix))) {
            return null;
        }
        $start = $suffix !== '' ? substr($path, 0, -strlen($suffix)) : $path;
        $marker = '/' . $this->settings['key'] . '/';
        $pivot = strrpos($start, $marker);
        if ($pivot === false) {
            return null;
        }
        $base = substr($start, 0, $pivot);
        if (!$this->accepts($base)) {
            return null;
        }
        $codes = array_flip($this->settings['attributes']);
        $filters = [];
        foreach (explode('/', substr($start, $pivot + strlen($marker))) as $group) {
            $parsed = $this->parseGroup($group, $codes);
            if ($parsed === null || isset($filters[$parsed['code']])) {
                return null;
            }
            $filters[$parsed['code']] = $parsed['selection'];
        }
        return ['base' => $base, 'filters' => $filters];
    }

    public function build(string $base, array $query): array
    {
        if (!$this->accepts($base)) {
            return ['path' => $base, 'query' => $query];
        }
        $groups = [];
        foreach ($query as $code => $value) {
            $alias = $this->settings['attributes'][$code] ?? null;
            if ($alias === null || $value === null) {
                continue;
            }
            $ids = Syntax::ids($value);
            if ($ids === null) {
                continue;
            }
            $values = [];
            $grouped = [];
            foreach ($this->groups[$code] ?? [] as $groupAlias => $members) {
                if (array_diff($members, $ids) === []) {
                    $first = $members[0];
                    $values[$first] = $groupAlias;
                    $grouped += array_fill_keys($members, true);
                }
            }
            foreach ($ids as $id) {
                if (!isset($grouped[$id])) {
                    $values[$id] = $this->options[$code][$id] ?? 'o' . $id;
                }
            }
            ksort($values, SORT_NUMERIC);
            $tokens = implode($this->settings['join'], array_map('rawurlencode', $values));
            $coded = $this->includesAttribute() || $tokens === $this->settings['key']
                || !$this->belongsTo($values, $code);
            $groups[$code] = ($coded ? rawurlencode($alias) . '~' : '') . $tokens;
        }
        if ($groups === []) {
            return ['path' => $base, 'query' => $query];
        }
        ksort($groups);
        $path = $this->prefix($base) . implode('/', $groups) . $this->settings['suffix'];
        if (strlen($path) > 1800) {
            return ['path' => $base, 'query' => $query];
        }
        return ['path' => $path, 'query' => array_diff_key($query, $groups)];
    }

    private function parseGroup(string $group, array $codes): ?array
    {
        $segments = explode('~', $group, 2);
        $coded = count($segments) === 2;
        $parts = array_map('rawurldecode', explode($this->settings['join'], $segments[$coded ? 1 : 0]));
        $code = $coded ? ($codes[rawurldecode($segments[0])] ?? null) : ($this->owners[$parts[0]] ?? null);
        if (!is_string($code) || (!$coded && !$this->belongsTo($parts, $code))) {
            return null;
        }
        $ids = [];
        $aliases = array_flip($this->options[$code] ?? []);
        foreach ($parts as $part) {
            if (isset($this->groups[$code][$part])) {
                $ids = [...$ids, ...$this->groups[$code][$part]];
            } elseif (isset($aliases[$part])) {
                $ids[] = (string) $aliases[$part];
            } elseif ($coded && preg_match('/^o([0-9]{1,10})$/D', $part, $match)) {
                $ids[] = $match[1];
            } else {
                return null;
            }
        }
        $ids = Syntax::ids(implode(',', $ids));
        return $ids === null ? null : ['code' => $code, 'selection' => implode(',', $ids)];
    }

    private function belongsTo(array $tokens, string $code): bool
    {
        foreach ($tokens as $token) {
            if (($this->owners[$token] ?? null) !== $code) {
                return false;
            }
        }
        return true;
    }

    private function includesAttribute(): bool
    {
        return $this->settings['include_attribute'] ?? true;
    }

    public function accepts(string $base): bool
    {
        if (!Syntax::base($base)) {
            return false;
        }
        $decoded = rawurldecode($base);
        foreach ($this->settings['exclude'] as $section) {
            if ($decoded === $section || str_starts_with($decoded, $section . '/')) {
                return false;
            }
        }
        return true;
    }

    public function key(): string
    {
        return $this->settings['key'];
    }

    public function prefix(string $base): string
    {
        return $base . '/' . $this->settings['key'] . '/';
    }
}
