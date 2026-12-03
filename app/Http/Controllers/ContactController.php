<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;

final class ContactController extends Controller
{
    private const string SUCCESS_MESSAGE = 'Thank you! Your message has been sent successfully. Our editorial team will review it within 48 hours.';

    public function show(): View
    {
        return view('pages.contact');
    }

    public function submit(Request $request): RedirectResponse|Response
    {
        $isHtmx = $request->header('HX-Request') === 'true';

        // Honeypot spam trap: silently ignore bot submissions that populate hidden field
        if (filled($request->input('website'))) {
            return $this->succeeded($isHtmx);
        }

        $validator = Validator::make($request->only(['name', 'email', 'message']), [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150'],
            'message' => ['required', 'string', 'max:3000'],
        ]);

        if ($validator->fails()) {
            if (! $isHtmx) {
                // Let Laravel turn this into the usual 302 + flashed error bag.
                throw new ValidationException($validator);
            }

            // htmx only swaps 2xx responses by default, so an inline validation
            // failure has to come back as 200 with the error markup; returning
            // 422 here would leave the visitor staring at an unchanged form.
            $bag = new ViewErrorBag;
            $bag->put('default', $validator->errors());

            return response()->view('pages.partials.contact-form', [
                'success' => null,
                'errors' => $bag,
                'values' => $request->only(['name', 'email', 'message']),
            ]);
        }

        $validated = $validator->validated();

        // Persist message via a dedicated contact log channel so LOG_LEVEL=error never suppresses submissions
        Log::build([
            'driver' => 'daily',
            'path' => storage_path('logs/contact.log'),
            'level' => 'info',
            'days' => 30,
        ])->info('Contact submission received', [
            'name' => str_replace(["\r", "\n"], ' ', (string) $validated['name']),
            'email' => str_replace(["\r", "\n"], ' ', (string) $validated['email']),
            'message' => trim((string) $validated['message']),
            'ip' => $request->ip(),
        ]);

        return $this->succeeded($isHtmx);
    }

    private function succeeded(bool $isHtmx): RedirectResponse|Response
    {
        if ($isHtmx) {
            return response()->view('pages.partials.contact-form', [
                'success' => self::SUCCESS_MESSAGE,
                'errors' => new ViewErrorBag,
            ]);
        }

        return back()->with('success', self::SUCCESS_MESSAGE);
    }
}
