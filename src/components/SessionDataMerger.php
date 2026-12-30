<?php

declare(strict_types=1);

namespace hipanel\components;

/**
 * Applies the changes that the current request made to the loaded session values
 * to the values stored by parallel requests.
 */
final class SessionDataMerger
{
    public function __construct(
        private readonly array $loaded,
        private readonly array $current,
        private readonly array $stored,
        private readonly string $flashParam,
    ) {
    }

    public function merge(): array
    {
        $merged = $this->applyChanges($this->loaded, $this->current, $this->stored);
        foreach ($this->getFlashNames() as $name) {
            $merged = $this->copyFlash($name, $this->chooseFlashSource($name), $merged);
        }

        return $merged;
    }

    private function applyChanges(array $before, array $after, array $target): array
    {
        $target = array_diff_key($target, array_diff_key($before, $after));
        foreach ($after as $key => $value) {
            if ($this->isChanged($key, $before, $after)) {
                $target[$key] = $this->applyChange($before[$key] ?? [], $value, $target[$key] ?? null);
            }
        }

        return $target;
    }

    private function isChanged(string|int $key, array $before, array $after): bool
    {
        return array_key_exists($key, $before) !== array_key_exists($key, $after)
            || serialize($before[$key] ?? null) !== serialize($after[$key] ?? null);
    }

    private function applyChange(mixed $before, mixed $after, mixed $target): mixed
    {
        $areMaps = $this->isMap($before) && $this->isMap($after) && $this->isMap($target);

        return $areMaps ? $this->applyChanges($before, $after, $target) : $after;
    }

    private function isMap(mixed $value): bool
    {
        return is_array($value) && ($value === [] || !array_is_list($value));
    }

    private function getFlashNames(): array
    {
        return array_keys($this->getFlashCounters($this->loaded) + $this->getFlashCounters($this->current));
    }

    private function getFlashCounters(array $values): array
    {
        return $values[$this->flashParam] ?? [];
    }

    private function chooseFlashSource(string|int $name): array
    {
        $isWrittenByCurrent = isset($this->current[$name]) && $this->isChanged($name, $this->loaded, $this->current);
        $isChangedByParallel = $this->isChanged($name, $this->loaded, $this->stored);

        return $isWrittenByCurrent || !$isChangedByParallel ? $this->current : $this->stored;
    }

    private function copyFlash(string|int $name, array $source, array $target): array
    {
        unset($target[$name], $target[$this->flashParam][$name]);
        $counter = $this->getFlashCounters($source)[$name] ?? null;
        if (isset($source[$name], $counter)) {
            $target[$name] = $source[$name];
            $target[$this->flashParam][$name] = $counter;
        }

        return $target;
    }
}
