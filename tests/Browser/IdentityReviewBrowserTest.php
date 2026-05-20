<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('renders the identity review with the shared curation styles applied', function (): void {
    visit('/identity')
        ->assertSee('Identity Review')
        ->assertDontSee('identity.partials.styles')
        ->assertScript("document.querySelector('link[rel=\"icon\"][href=\"/favicon.svg\"]') !== null")
        ->assertScript("document.querySelector('[wire\\\\:click]') !== null")
        ->assertScript("document.querySelector('[wire\\\\:transition]') !== null")
        ->assertScript("Array.from(document.styleSheets).some(sheet => Array.from(sheet.cssRules || []).some(rule => rule.cssText.includes('.candidate.is-exiting')))")
        ->assertScript("getComputedStyle(document.body).margin === '0px'")
        ->assertScript("getComputedStyle(document.querySelector('.stat')).borderRadius === '8px'");
});
