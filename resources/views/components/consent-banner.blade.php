{{--
    Lightweight consent banner.
    - Stores the visitor's choice in localStorage (`t4s-consent`).
    - Applies Google Consent Mode v2 signals via `gtag('consent', 'update', ...)`.
    - Google Funding Choices (when configured) remains the certified CMP for
      EEA/UK ad serving; this banner gates our own analytics defaults.
--}}
<div
    x-data="consentBanner"
    x-cloak
    x-show="visible"
    x-transition.opacity.duration.200ms
    role="dialog"
    aria-live="polite"
    aria-label="Cookie consent"
    class="fixed inset-x-0 bottom-0 z-[90] p-4 sm:p-6"
>
    <div class="mx-auto max-w-4xl rounded-3xl border border-base-300 bg-base-100 shadow-2xl p-5 sm:p-6">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="text-sm sm:text-base text-base-content/80 leading-relaxed">
                <p class="font-bold text-base-content mb-1">Cookies &amp; privacy</p>
                <p>
                    We use Google Analytics to understand traffic and Google AdSense to keep these tools free.
                    Your inputs never leave your browser — calculations run 100% locally.
                    See our <a href="{{ url('/privacy') }}" class="link link-primary font-semibold">Privacy Policy</a>.
                </p>
            </div>
            <div class="flex shrink-0 items-center gap-3">
                <button
                    type="button"
                    @click="reject()"
                    class="btn btn-ghost min-h-11 h-11 px-5 rounded-full border border-base-300"
                >
                    Reject
                </button>
                <button
                    type="button"
                    @click="accept()"
                    class="btn btn-primary min-h-11 h-11 px-6 rounded-full font-bold"
                >
                    Accept
                </button>
            </div>
        </div>
    </div>
</div>
