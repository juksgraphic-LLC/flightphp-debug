<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Bar;

use flight\Engine;
use flight\net\Request;
use Juksgraphic\FlightDebug\Tracy\TemplateRenderer;
use Throwable;

/**
 * Injects the bar or sends htmx summaries.
 *
 * Never breaks a response: any failure leaves the body intact.
 */
final class DebugBar
{
    /** Summary header for htmx partial requests. */
    public const string HEADER = 'X-JG-Debug';

    private const string CSS_FILE = __DIR__ . '/../../assets/bar.css';
    private const string JS_FILE = __DIR__ . '/../../assets/bar.js';

    private const int JSON_FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR;

    /**
     * Build the debug bar.
     *
     * @param Engine           $app         Flight application
     * @param Eligibility      $eligibility Injection rules
     * @param BarInjector      $injector    Inserts the HTML
     * @param SnapshotBuilder  $snapshots   Request data
     * @param TemplateRenderer $renderer    Template renderer
     * @param string           $nonceKey    Flight var holding the CSP nonce
     */
    public function __construct(
        private readonly Engine $app,
        private readonly Eligibility $eligibility,
        private readonly BarInjector $injector,
        private readonly SnapshotBuilder $snapshots,
        private readonly TemplateRenderer $renderer,
        private readonly string $nonceKey = 'csp_nonce',
    ) {
    }

    /**
     * Response body callback entry point.
     *
     * @param string $body Response body about to be sent
     * @return string
     */
    public function handle(string $body): string
    {
        try {
            $response = $this->app->response();
            $refusal = $this->eligibility->refusal(
                $this->app->request()->method,
                Request::getHeaders(),
                $response->status(),
                $this->responseHeaders(),
                $body,
            );

            if ($refusal === null) {
                return $this->injector->inject($body, $this->render($this->snapshots->build()));
            }

            if ($refusal === Eligibility::HTMX_PARTIAL) {
                $summary = $this->snapshots->compact($this->snapshots->build());
                $response->header(self::HEADER, (string) json_encode($summary, JSON_PARTIAL_OUTPUT_ON_ERROR));
            }
        } catch (Throwable) {
            // Debug tooling must never break the page
        }

        return $body;
    }

    /**
     * Render the bar with inline assets.
     *
     * @param array<string, mixed> $snapshot Request snapshot
     * @return string
     */
    public function render(array $snapshot): string
    {
        $nonce = $this->app->get($this->nonceKey);

        return $this->renderer->render('bar.phtml', [
            'json' => (string) json_encode($snapshot, self::JSON_FLAGS),
            'css' => (string) file_get_contents(self::CSS_FILE),
            'js' => (string) file_get_contents(self::JS_FILE),
            'nonce' => is_string($nonce) && $nonce !== '' ? $nonce : null,
        ]);
    }

    /**
     * Flight headers plus raw header() calls.
     *
     * @return array<string, mixed>
     */
    private function responseHeaders(): array
    {
        $headers = [];

        foreach (headers_list() as $line) {
            [$name, $value] = array_pad(explode(':', $line, 2), 2, '');
            $headers[trim($name)] = trim($value);
        }

        return [...$headers, ...$this->app->response()->getHeaders()];
    }
}
