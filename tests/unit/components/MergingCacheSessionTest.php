<?php

declare(strict_types=1);

namespace hipanel\tests\unit\components;

use hipanel\components\MergingCacheSession;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use yii\caching\ArrayCache;

class MergingCacheSessionTest extends TestCase
{
    private const SESSION_ID = 'parallel-requests';

    #[RunInSeparateProcess]
    public function testSlowerParallelRequestKeepsSuccessMessage(): void
    {
        $messages = $this->messagesOnNextPage(
            slowerRequest: static fn(MergingCacheSession $session) => null,
            parallelRequest: static fn(MergingCacheSession $session) => $session->addFlash('success', 'Saved'),
        );

        $this->assertSame(['Saved'], $messages);
    }

    #[RunInSeparateProcess]
    public function testShowingOldMessageKeepsMessageOfParallelSave(): void
    {
        $messages = $this->messagesOnNextPage(
            slowerRequest: static fn(MergingCacheSession $session) => $session->removeFlash('success'),
            parallelRequest: static fn(MergingCacheSession $session) => $session->addFlash('success', 'Saved'),
            oldMessage: 'Old',
        );

        $this->assertContains('Saved', $messages);
    }

    #[RunInSeparateProcess]
    public function testSaveKeepsItsMessageWhenParallelPageShowsOldOne(): void
    {
        $messages = $this->messagesOnNextPage(
            slowerRequest: static fn(MergingCacheSession $session) => $session->addFlash('success', 'Saved'),
            parallelRequest: static fn(MergingCacheSession $session) => $session->removeFlash('success'),
            oldMessage: 'Old',
        );

        $this->assertContains('Saved', $messages);
    }

    private function messagesOnNextPage(
        callable $slowerRequest,
        callable $parallelRequest,
        ?string $oldMessage = null,
    ): array {
        $cacheBeforeRequests = $this->createCache($oldMessage);
        $cache = $this->createCache($oldMessage);

        $session = $this->openSession($cache);
        $parallelRequest($session);
        $session->close();

        $session = $this->openSession($cacheBeforeRequests);
        $slowerRequest($session);
        $session->cache = $cache;
        $session->close();

        return $this->openSession($cache)->getAllFlashes()['success'] ?? [];
    }

    private function createCache(?string $oldMessage): ArrayCache
    {
        $cache = new ArrayCache();
        if ($oldMessage !== null) {
            $session = $this->openSession($cache);
            $session->addFlash('success', $oldMessage);
            $session->close();
        }

        return $cache;
    }

    private function openSession(ArrayCache $cache): MergingCacheSession
    {
        $session = new MergingCacheSession(['cache' => $cache, 'useCookies' => false]);
        $session->setId(self::SESSION_ID);
        $session->open();

        return $session;
    }
}
