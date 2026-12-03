<?php

declare(strict_types=1);

/**
 * The contact form is progressively enhanced with htmx: the same endpoint
 * returns a redirect for normal posts and a swap-ready partial for
 * `HX-Request: true`. Both paths have to keep working.
 */
it('returns a redirect for a normal form post', function (): void {
    $response = $this->post('/contact', [
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
        'message' => 'Hello from the no-JavaScript path.',
    ]);

    $response->assertRedirect()->assertSessionHas('success');
});

it('swaps inline validation errors for an htmx post', function (): void {
    $response = $this->withHeader('HX-Request', 'true')->post('/contact', [
        'name' => str_repeat('A', 120),
        'email' => 'jane@example.com',
        'message' => 'Too long a name.',
    ]);

    $response->assertOk()
        ->assertSee('id="contact-form"', false)
        ->assertSee('must not be greater than 100 characters', false)
        ->assertDontSee('Thank you! Your message has been sent successfully', false);

    // The typed values come back so the visitor does not retype everything.
    expect($response->getContent())
        ->toContain('value="'.str_repeat('A', 120).'"')
        ->toContain('Too long a name.');
});

it('swaps a success message for a valid htmx post', function (): void {
    $response = $this->withHeader('HX-Request', 'true')->post('/contact', [
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
        'message' => 'Hello from the htmx path.',
    ]);

    $response->assertOk()
        ->assertSee('Thank you! Your message has been sent successfully')
        ->assertDontSee('<form', false);
});

it('keeps the honeypot silent for an htmx post', function (): void {
    $response = $this->withHeader('HX-Request', 'true')->post('/contact', [
        'website' => 'https://spam.example',
        'name' => 'Bot',
        'email' => 'bot@example.com',
        'message' => 'buy now',
    ]);

    $response->assertOk()->assertSee('Thank you! Your message has been sent successfully');
});
