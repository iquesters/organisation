<?php

namespace Iquesters\Organisation\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Iquesters\Foundation\System\Traits\Loggable;
use Iquesters\Organisation\Models\Organisation;

/**
 * What other modules add to an organisation's public page (/o/{uid}), without
 * this module knowing them: buttons at the top (e.g. community's "Join as
 * member", commerce's "Donate") and sections (e.g. event's "Events").
 *
 * In a module's service provider (only when this module is installed):
 *
 *     app(PublicPage::class)->action('membership', fn (Organisation $o, ?Authenticatable $user) => [
 *         'label' => 'Join as member', 'url' => '…', 'icon' => 'fa-user-plus',
 *         'variant' => 'primary',   // primary | outline | success | muted
 *         'note' => 'Sign in to apply.',
 *     ], 10);
 *     app(PublicPage::class)->section('events', fn (Organisation $o, ?Authenticatable $user) => view('…', […])->render(), 20);
 *
 * A callback returns null to show nothing for that organisation or viewer.
 * Sections use the page's styles: .op-card, .op-label, .op-btn, --op-from / --op-to.
 */
class PublicPage
{
    use Loggable;

    /** @var array<string, array{order: int, resolve: callable}> */
    private array $actions = [];

    /** @var array<string, array{order: int, render: callable}> */
    private array $sections = [];

    public const VARIANTS = ['primary', 'outline', 'success', 'muted'];

    public function action(string $key, callable $resolve, int $order = 50): void
    {
        $this->actions[$key] = ['order' => $order, 'resolve' => $resolve];
    }

    public function section(string $key, callable $render, int $order = 50): void
    {
        $this->sections[$key] = ['order' => $order, 'render' => $render];
    }

    /**
     * The buttons for this organisation and viewer, in order.
     *
     * @return array<int, array{key: string, label: string, url: string, icon: ?string, variant: string, note: ?string}>
     */
    public function actionsFor(Organisation $organisation, ?Authenticatable $user): array
    {
        $out = [];
        foreach ($this->sorted($this->actions) as $key => $entry) {
            $action = $this->safely($key, fn () => ($entry['resolve'])($organisation, $user));
            if (! is_array($action) || empty($action['label']) || empty($action['url'])) {
                continue;
            }
            $out[] = [
                'key' => $key,
                'label' => (string) $action['label'],
                'url' => (string) $action['url'],
                'icon' => isset($action['icon']) ? (string) $action['icon'] : null,
                'variant' => in_array($action['variant'] ?? null, self::VARIANTS, true) ? $action['variant'] : 'outline',
                'note' => isset($action['note']) ? (string) $action['note'] : null,
            ];
        }

        return $out;
    }

    /**
     * The sections' HTML for this organisation and viewer, in order.
     *
     * @return array<int, array{key: string, html: string}>
     */
    public function sectionsFor(Organisation $organisation, ?Authenticatable $user): array
    {
        $out = [];
        foreach ($this->sorted($this->sections) as $key => $entry) {
            $html = $this->safely($key, fn () => ($entry['render'])($organisation, $user));
            if (is_string($html) && trim($html) !== '') {
                $out[] = ['key' => $key, 'html' => $html];
            }
        }

        return $out;
    }

    private function sorted(array $entries): array
    {
        uasort($entries, fn ($a, $b) => $a['order'] <=> $b['order']);

        return $entries;
    }

    /** One module's failure never takes the public page down: it is left out and logged. */
    private function safely(string $key, callable $call): mixed
    {
        try {
            return $call();
        } catch (\Throwable $e) {
            static::logError('Public page part failed', ['part' => $key, 'error' => $e->getMessage()]);

            return null;
        }
    }
}
