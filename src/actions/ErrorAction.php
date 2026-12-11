<?php

declare(strict_types=1);

namespace hipanel\actions;

use Yii;
use yii\web\BadRequestHttpException;

class ErrorAction extends \yii\web\ErrorAction
{
    private const CSRF_FAILURE_MESSAGE = 'Unable to verify your data submission.';
    private const EXPIRED_FORM_MESSAGE = 'The page has expired, so your last action was not done. Please try again.';

    public function run()
    {
        $returnUrl = $this->findExpiredFormReturnUrl();
        if ($returnUrl !== null) {
            Yii::$app->session->addFlash('warning', Yii::t('hipanel', self::EXPIRED_FORM_MESSAGE));

            return $this->controller->redirect($returnUrl);
        }

        return parent::run();
    }

    private function findExpiredFormReturnUrl(): ?string
    {
        if (!$this->isCsrfFailure() || Yii::$app->request->getIsAjax()) {
            return null;
        }

        $referrer = Yii::$app->request->getReferrer();
        if ($referrer === null || parse_url($referrer, PHP_URL_HOST) !== Yii::$app->request->getHostName()) {
            return null;
        }

        return $referrer;
    }

    private function isCsrfFailure(): bool
    {
        return $this->exception instanceof BadRequestHttpException
            && $this->exception->getMessage() === Yii::t('yii', self::CSRF_FAILURE_MESSAGE);
    }
}
