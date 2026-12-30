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
        $slowRequestCache = new ArrayCache();
        $saveRequestCache = new ArrayCache();

        $saveRequest = $this->openSession($saveRequestCache);
        $saveRequest->addFlash('success', 'Saved');
        $saveRequest->close();

        $slowRequest = $this->openSession($slowRequestCache);
        $slowRequest->cache = $saveRequestCache;
        $slowRequest->close();

        $nextPage = $this->openSession($saveRequestCache);

        $this->assertSame(['success' => ['Saved']], $nextPage->getAllFlashes());
    }

    private function openSession(ArrayCache $cache): MergingCacheSession
    {
        $session = new MergingCacheSession(['cache' => $cache, 'useCookies' => false]);
        $session->setId(self::SESSION_ID);
        $session->open();

        return $session;
    }
}
