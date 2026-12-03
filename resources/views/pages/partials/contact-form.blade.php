{{--
    Contact form.

    Rendered twice: inside the page, and as the htmx swap target after a POST.
    Keeping one partial means a visitor sees identical markup, validation
    errors and success state whether JavaScript is available or not.
--}}
@php
    $successMessage = $success ?? session('success');
    $errorBag = $errors ?? new \Illuminate\Support\ViewErrorBag;
    $formValues = $values ?? [
        'name' => old('name'),
        'email' => old('email'),
        'message' => old('message'),
    ];
@endphp

<div id="contact-form">
    @if($successMessage)
        <div class="alert alert-success rounded-2xl font-semibold shadow-xs flex items-center gap-3" role="status">
            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
            </svg>
            <span>{{ $successMessage }}</span>
        </div>
    @else
        @if($errorBag->any())
            <div role="alert" class="alert alert-error rounded-2xl mb-8 font-semibold shadow-xs">
                <ul class="list-disc pl-5 text-sm space-y-1">
                    @foreach($errorBag->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <x-tool-paper class="p-6 sm:p-8">
            <form
                action="{{ route('contact') }}"
                method="POST"
                hx-post="{{ route('contact') }}"
                hx-target="#contact-form"
                hx-swap="outerHTML"
                hx-disabled-elt="find button[type='submit']"
                class="space-y-5"
            >
                @csrf
                <div class="hidden" aria-hidden="true">
                    <label for="contact-website">Leave blank</label>
                    <input id="contact-website" type="text" name="website" tabindex="-1" autocomplete="off" />
                </div>

                <div class="form-control w-full">
                    <label for="contact-name" class="label"><span class="label-text font-semibold text-sm">Your Name</span></label>
                    <input id="contact-name" type="text" name="name" value="{{ $formValues['name'] ?? '' }}" required placeholder="Jane Doe" autocomplete="name" class="input input-bordered rounded-xl w-full @error('name') input-error @enderror" />
                    @error('name')
                        <span class="text-xs text-error mt-1 font-medium">{{ $message }}</span>
                    @enderror
                </div>

                <div class="form-control w-full">
                    <label for="contact-email" class="label"><span class="label-text font-semibold text-sm">Email Address</span></label>
                    <input id="contact-email" type="email" name="email" value="{{ $formValues['email'] ?? '' }}" required placeholder="jane@example.com" autocomplete="email" class="input input-bordered rounded-xl w-full @error('email') input-error @enderror" />
                    @error('email')
                        <span class="text-xs text-error mt-1 font-medium">{{ $message }}</span>
                    @enderror
                </div>

                <div class="form-control w-full">
                    <label for="contact-message" class="label"><span class="label-text font-semibold text-sm">Message</span></label>
                    <textarea id="contact-message" name="message" rows="5" required placeholder="Tell us what you need help with or suggest a tool..." class="textarea textarea-bordered rounded-xl w-full text-base @error('message') textarea-error @enderror">{{ $formValues['message'] ?? '' }}</textarea>
                    @error('message')
                        <span class="text-xs text-error mt-1 font-medium">{{ $message }}</span>
                    @enderror
                </div>

                <button type="submit" class="btn btn-primary rounded-xl w-full sm:w-auto px-8 min-h-[44px]">
                    <span class="htmx-indicator">Sending&hellip;</span>
                    <span class="htmx-label">Send Message</span>
                </button>
            </form>
        </x-tool-paper>
    @endif
</div>
