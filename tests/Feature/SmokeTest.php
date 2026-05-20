<?php

declare(strict_types=1);

it('returns a successful response for the root route', function (): void {
    $this->get('/')
        ->assertOk()
        ->assertSee('Turn personal archives into traceable memory.', false);
});

it('serves the generated site assets through Laravel', function (): void {
    $this->get('/norner/assets/site.css')
        ->assertOk()
        ->assertHeader('content-type', 'text/css; charset=UTF-8');
});
