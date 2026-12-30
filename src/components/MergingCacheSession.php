<?php

declare(strict_types=1);

namespace hipanel\components;

use yii\web\CacheSession;

/**
 * Writes back only the values changed by the current request and keeps
 * the changes that parallel requests of the same session have stored meanwhile.
 */
class MergingCacheSession extends CacheSession
{
    private ?string $loadedId = null;

    private string $loadedData = '';

    public function readSession($id)
    {
        $this->loadedId = $id;
        $this->loadedData = parent::readSession($id);

        return $this->loadedData;
    }

    public function writeSession($id, $data)
    {
        if ($id === $this->loadedId) {
            $storedData = parent::readSession($id);
            if ($storedData !== '' && $storedData !== $this->loadedData) {
                $data = $this->mergeIntoStored($storedData, $data);
            }
        }

        return parent::writeSession($id, $data);
    }

    private function mergeIntoStored(string $storedData, string $currentData): string
    {
        $current = $_SESSION;
        $loaded = $this->decode($this->loadedData);
        $stored = $this->decode($storedData);

        $merged = $this->applyChanges($loaded, $current, $stored);
        $_SESSION = $this->applyFlashChanges($loaded, $current, $stored, $merged);
        $mergedData = session_encode();
        $_SESSION = $current;

        return $mergedData === false ? $currentData : $mergedData;
    }

    private function decode(string $data): array
    {
        $_SESSION = [];
        if ($data !== '') {
            session_decode($data);
        }

        return $_SESSION;
    }

    private function applyChanges(array $loaded, array $current, array $stored): array
    {
        foreach (array_diff_key($loaded, $current) as $key => $value) {
            unset($stored[$key]);
        }

        foreach ($current as $key => $value) {
            $old = $loaded[$key] ?? null;
            if (array_key_exists($key, $loaded) && serialize($old) === serialize($value)) {
                continue;
            }
            if ($this->isMergeable($value) && $this->isMergeable($old ?? []) && $this->isMergeable($stored[$key] ?? null)) {
                $stored[$key] = $this->applyChanges($old ?? [], $value, $stored[$key]);
            } else {
                $stored[$key] = $value;
            }
        }

        return $stored;
    }

    private function applyFlashChanges(array $loaded, array $current, array $stored, array $merged): array
    {
        $counters = $stored[$this->flashParam] ?? [];
        $names = array_keys(($loaded[$this->flashParam] ?? []) + ($current[$this->flashParam] ?? []));
        foreach ($names as $name) {
            $isWritten = isset($current[$name]) && $this->isChanged($name, $loaded, $current);
            $source = $isWritten || !$this->isChanged($name, $loaded, $stored) ? $current : $stored;

            unset($merged[$name], $counters[$name]);
            if (isset($source[$name], $source[$this->flashParam][$name])) {
                $merged[$name] = $source[$name];
                $counters[$name] = $source[$this->flashParam][$name];
            }
        }
        $merged[$this->flashParam] = $counters;

        return $merged;
    }

    private function isChanged(string|int $name, array $before, array $after): bool
    {
        return serialize($before[$name] ?? null) !== serialize($after[$name] ?? null);
    }

    private function isMergeable(mixed $value): bool
    {
        return is_array($value) && ($value === [] || !array_is_list($value));
    }
}
