<?php

declare(strict_types=1);

namespace hipanel\tests\unit\actions;

use hipanel\models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yii;
use yii\i18n\PhpMessageSource;
use yii\web\Application;
use yii\web\BadRequestHttpException;
use yii\web\Response;
use yii\web\Session;
use Yiisoft\Composer\Config\Builder;

class ExpiredFormRedirectingErrorActionTest extends TestCase
{
    private const HOST_INFO = 'https://panel.example.com';
    private const FORM_PAGE = self::HOST_INFO . '/client/contact/view?id=1';
    private const CSRF_FAILURE_MESSAGE = 'Unable to verify your data submission.';
    private const EXPIRED_FORM_MESSAGE = 'The page has expired, so your last action was not done. Please try again.';

    protected function tearDown(): void
    {
        unset($_SERVER['REQUEST_METHOD'], $_SERVER['HTTP_REFERER']);
        Yii::$app->errorHandler->unregister();
        Yii::$app = null;
    }

    public function testStaleFormFromOwnPageIsSentBackWithWarning(): void
    {
        $session = $this->bootApplication(self::FORM_PAGE);
        $session->expects($this->once())->method('addFlash')->with('warning', self::EXPIRED_FORM_MESSAGE);

        $result = $this->renderError(new BadRequestHttpException(self::CSRF_FAILURE_MESSAGE));

        $this->assertInstanceOf(Response::class, $result);
        $this->assertSame(302, $result->getStatusCode());
        $this->assertSame(self::FORM_PAGE, $result->getHeaders()->get('Location'));
    }

    public static function foreignReferrers(): array
    {
        return [
            'no referrer' => [null],
            'another site' => ['https://elsewhere.example.org/client/contact/view?id=1'],
        ];
    }

    #[DataProvider('foreignReferrers')]
    public function testStaleTokenWithoutOwnReferrerStillShowsErrorPage(?string $referrer): void
    {
        $session = $this->bootApplication($referrer);
        $session->expects($this->never())->method('addFlash');

        $result = $this->renderError(new BadRequestHttpException(self::CSRF_FAILURE_MESSAGE));

        $this->assertIsString($result);
        $this->assertSame(400, Yii::$app->response->getStatusCode());
    }

    public function testOtherBadRequestStillShowsErrorPage(): void
    {
        $session = $this->bootApplication(self::FORM_PAGE);
        $session->expects($this->never())->method('addFlash');

        $result = $this->renderError(new BadRequestHttpException('Missing required parameters: id'));

        $this->assertIsString($result);
        $this->assertSame(400, Yii::$app->response->getStatusCode());
    }

    private function bootApplication(?string $referrer): Session
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        if ($referrer !== null) {
            $_SERVER['HTTP_REFERER'] = $referrer;
        }

        $web = require Builder::path('web');
        new Application([
            'id' => 'test',
            'basePath' => dirname(__DIR__, 3),
            'layout' => false,
            'container' => [
                'definitions' => $web['container']['definitions'],
            ],
            'modules' => [
                'monitoring' => $web['modules']['monitoring'],
            ],
            'components' => [
                'errorHandler' => $web['components']['errorHandler'],
                'request' => [
                    'cookieValidationKey' => 'test',
                    'hostInfo' => self::HOST_INFO,
                ],
                'user' => [
                    'identityClass' => User::class,
                    'enableSession' => false,
                ],
                'assetManager' => [
                    'bundles' => false,
                ],
                'i18n' => [
                    'translations' => [
                        '*' => ['class' => PhpMessageSource::class],
                    ],
                ],
            ],
        ]);

        $session = $this->createMock(Session::class);
        Yii::$app->set('session', $session);

        return $session;
    }

    private function renderError(BadRequestHttpException $exception): mixed
    {
        Yii::$app->errorHandler->exception = $exception;

        return Yii::$app->runAction(Yii::$app->errorHandler->errorAction);
    }
}
