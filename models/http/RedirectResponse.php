<?php

declare(strict_types=1);

namespace app\models\http;

use app\components\UrlHelper;
use app\models\settings\Layout;
use yii\helpers\Url;
use yii\web\Response;

class RedirectResponse implements ResponseInterface
{
    public const REDIRECT_PERMANENT = 301;
    public const REDIRECT_FOUND = 302;
    public const REDIRECT_TEMPORARY = 307;

    private string $url;
    private int $status;

    public function __construct(string|SafeUrl $url, int $status = 302)
    {
        $this->url = $this->sanitizeRedirect($url);
        $this->status = $status;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function renderYii(Layout $layoutParams, Response $response): ?string
    {
        $response->redirect(Url::to($this->url), $this->status);

        return null;
    }

    private function sanitizeRedirect(string|SafeUrl $url): string
    {
        if ($url instanceof SafeUrl) {
            return $url->getUrl();
        }

        $filtered = filter_var($url, FILTER_SANITIZE_URL);
        if (!$filtered) {
            return '/';
        }
        return UrlHelper::sanitizeLocalUrl($filtered, '/');
    }
}
