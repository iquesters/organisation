<?php

namespace Iquesters\Organisation\Config;

use Iquesters\Foundation\Enums\Module;
use Iquesters\Foundation\Support\BaseConf;

class OrganisationConf extends BaseConf
{
    // Inherited property of BaseConf, must initialize
    protected ?string $identifier = Module::ORGANISATION;

    protected string $organisation_layout;

    /**
     * The attendee pages served here: an organisation's public page (/o/{uid})
     * and the list of communities (/explore/communities). Off: they go to the
     * public site (foundation public_site_url) at the same path. Pictures and
     * the Terms / Privacy pages stay on.
     */
    protected bool $public_pages;

    /**
     * Anyone signed in may start hosting (/start): it creates their page (just
     * them, or a community) and makes them its admin. Off: only super-admins
     * create organisations.
     */
    protected bool $self_start;

    /**
     * Start hosting offers *Just me*: one person hosts under their own name.
     * Off: Start hosting makes an organisation only (its name, and what other
     * modules ask, e.g. the kind of community). Pages made before stay as they are.
     */
    protected bool $personal_hosting;

    protected function prepareDefault(BaseConf $default_values)
    {
        $default_values->organisation_layout = 'organisation::layouts.package';
        $default_values->public_pages = true;
        $default_values->self_start = false;
        $default_values->personal_hosting = true;
    }

    protected function rules(): array
    {
        return [
            'public_pages' => 'boolean',
            'self_start' => 'boolean',
            'personal_hosting' => 'boolean',
        ];
    }
}
