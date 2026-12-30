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
            if ($this->isChangedByParallelRequest($storedData)) {
                $data = $this->mergeInto($storedData) ?? $data;
            }
        }

        return parent::writeSession($id, $data);
    }

    private function isChangedByParallelRequest(string $storedData): bool
    {
        return $storedData !== '' && $storedData !== $this->loadedData;
    }

    private function mergeInto(string $storedData): ?string
    {
        $current = $_SESSION;
        try {
            $merger = new SessionDataMerger(
                loaded: $this->decode($this->loadedData),
                current: $current,
                stored: $this->decode($storedData),
                flashParam: $this->flashParam,
            );

            return $this->encode($merger->merge());
        } finally {
            $_SESSION = $current;
        }
    }

    private function decode(string $data): array
    {
        $_SESSION = [];
        if ($data !== '') {
            session_decode($data);
        }

        return $_SESSION;
    }

    private function encode(array $values): ?string
    {
        $_SESSION = $values;
        $data = session_encode();

        return $data === false ? null : $data;
    }
}
