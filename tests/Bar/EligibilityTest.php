<?php

declare(strict_types=1);

namespace Juksgraphic\FlightDebug\Tests\Bar;

use Juksgraphic\FlightDebug\Bar\Eligibility;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class EligibilityTest extends TestCase
{
    private const string PAGE = '<html><body><p>Hi</p></body></html>';

    #[Test]
    public function acceptsPlainHtmlPages(): void
    {
        $eligibility = new Eligibility();

        self::assertNull($eligibility->refusal('GET', [], 200, [], self::PAGE));
        self::assertNull($eligibility->refusal('GET', [], 200, ['Content-Type' => 'text/html; charset=utf-8'], self::PAGE));
        self::assertNull($eligibility->refusal('POST', [], 422, [], self::PAGE));
        self::assertNull($eligibility->refusal('GET', ['Hx-Request' => 'true', 'Hx-Boosted' => 'true'], 200, [], self::PAGE));
    }

    #[Test]
    public function acceptsHxLocationPageNavigations(): void
    {
        // HX-Location: not boosted, targets <body> (no HX-Target), full document
        self::assertNull((new Eligibility())->refusal('GET', ['Hx-Request' => 'true'], 200, [], '<!doctype html><HTML lang="en"><body>x</body></html>'));
    }

    #[Test]
    public function keepsTargetedFullPagesAsFragments(): void
    {
        $refusal = (new Eligibility())->refusal('GET', ['Hx-Request' => 'true', 'Hx-Target' => 'slot'], 200, [], self::PAGE);

        self::assertSame(Eligibility::HTMX_PARTIAL, $refusal);
    }

    /**
     * One case per refusal rule.
     *
     * @return array<string, array{string, array<string, string>, int, array<string, mixed>, string, string}>
     */
    public static function refusals(): array
    {
        return [
            'opted out' => ['GET', [], 200, [Eligibility::SKIP_HEADER => '1'], self::PAGE, Eligibility::SKIPPED],
            'HEAD request' => ['HEAD', [], 200, [], self::PAGE, Eligibility::HEAD],
            'htmx fragment' => ['GET', ['Hx-Request' => 'true'], 200, [], '<tr><td>row</td></tr></body>', Eligibility::HTMX_PARTIAL],
            'classic AJAX' => ['GET', ['X-Requested-With' => 'XMLHttpRequest'], 200, [], self::PAGE, Eligibility::AJAX],
            'no content' => ['GET', [], 204, [], self::PAGE, Eligibility::STATUS],
            'not modified' => ['GET', [], 304, [], self::PAGE, Eligibility::STATUS],
            'redirect' => ['POST', [], 302, [], self::PAGE, Eligibility::STATUS],
            'JSON' => ['GET', [], 200, ['Content-Type' => 'application/json'], self::PAGE, Eligibility::NOT_HTML],
            'CSV' => ['GET', [], 200, ['content-type' => ['text/csv']], self::PAGE, Eligibility::NOT_HTML],
            'download' => ['GET', [], 200, ['Content-Disposition' => 'attachment; filename="a.html"'], self::PAGE, Eligibility::ATTACHMENT],
            'gzip' => ['GET', [], 200, ['Content-Encoding' => 'gzip'], self::PAGE, Eligibility::ENCODED],
            'already injected' => ['GET', [], 200, [], '<body>' . Eligibility::MARKER . '</body>', Eligibility::ALREADY_INJECTED],
            'fragment without body tag' => ['GET', [], 200, [], '<div>fragment</div>', Eligibility::NO_BODY_TAG],
        ];
    }

    /**
     * @param array<string, string> $request
     * @param array<string, mixed>  $response
     */
    #[Test]
    #[DataProvider('refusals')]
    public function refusesIneligibleResponses(string $method, array $request, int $status, array $response, string $body, string $reason): void
    {
        self::assertSame($reason, (new Eligibility())->refusal($method, $request, $status, $response, $body));
    }
}
