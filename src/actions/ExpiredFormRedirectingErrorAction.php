<?php

declare(strict_types=1);

namespace hipanel\actions;

use Yii;
use yii\web\BadRequestHttpException;
use yii\web\Response;

class ExpiredFormRedirectingErrorAction extends \hiqdev\yii2\monitoring\actions\ErrorAction
{
    private const CSRF_FAILURE_MESSAGE = 'Unable to verify your data submission.';
    private const EXPIRED_FORM_MESSAGE = 'The page has expired, so your last action was not done. Please try again.';

    public function run()
    {
        $formPage = $this->findExpiredFormPage();
        if ($formPage === null) {
            return parent::run();
        }

        return $this->returnToFormPage($formPage);
    }

    private function findExpiredFormPage(): ?string
    {
        if (!$this->isExpiredFormSubmission()) {
            return null;
        }

        return $this->findSameSiteReferrer();
    }

    private function isExpiredFormSubmission(): bool
    {
        return $this->isCsrfFailure() && !Yii::$app->request->getIsAjax();
    }

    private function isCsrfFailure(): bool
    {
        return $this->exception instanceof BadRequestHttpException
            && $this->exception->getMessage() === Yii::t('yii', self::CSRF_FAILURE_MESSAGE);
    }

    private function findSameSiteReferrer(): ?string
    {
        $request = Yii::$app->request;
        $referrer = $request->getReferrer();
        if ($referrer === null || parse_url($referrer, PHP_URL_HOST) !== $request->getHostName()) {
            return null;
        }

        return $referrer;
    }

    private function returnToFormPage(string $url): Response
    {
        Yii::$app->session->addFlash('warning', Yii::t('hipanel', self::EXPIRED_FORM_MESSAGE));

        return $this->controller->redirect($url);
    }
}
