@extends('people-choice.layout')

@section('title', 'Audience Poll')

@if (config('koita.recaptcha.site_key'))
    @push('scripts')
        <script src="https://www.google.com/recaptcha/api.js" async defer></script>
    @endpush
@endif

@section('poll_content')
<style>
.top-marquee {
  display: none;
}
header.nav {
  top: 0px;
}
.poll-panel {
  padding: clamp(22px, 5vw, 22px);
  margin-top: 30px;
}
.poll-intro {
	font-size: 14px;
  margin-bottom: 10px;
}
.poll-field input {
  min-height: 40px;
}
.poll-button.poll-wide {
  background: var(--gold);
  color: var(--ink);
  border: 1.5px solid var(--gold);
  font-size: 1.2rem;
  font-family: var(--font);
  font-weight: 700;
  transition: transform .3s var(--ease),box-shadow .3s var(--ease),background .3s,color .3s;
}
.poll-panel h1 {
  font-size: clamp(1.50rem, 5vw, 1.45rem);
}
.poll-button.poll-wide:hover {
  transform: translateY(-2px);
}
.poll-consent {
  font-size: 11px;
}
.poll-consent input {
  margin: -2px 0 0;
}
.poll-hint {
  font-size: 14px;
}
.poll-error {
  font-size: 10px;
}
</style>
    <main class="poll-auth">
        <div class="poll-panel">
            <h1>Audience Choice Awards</h1>
            <p class="poll-intro">To participate, please enter your name and email address.</p>

            <form id="poll-register" method="POST" action="{{ route('people-choice.register') }}">
                @csrf
                <div class="poll-field">
                    <input id="poll-name" name="name" value="{{ old('name') }}" autocomplete="name"
                           placeholder="Enter Your Full Name" maxlength="255" required>
                    @error('name') <p class="poll-error" role="alert">{{ $message }}</p> @enderror
                </div>
                <div class="poll-field">
                    <input id="poll-email" name="email" type="email" value="{{ old('email') }}" autocomplete="email"
                           placeholder="Enter Your Email Address" maxlength="255" aria-describedby="poll-email-hint" required>
                    <p id="poll-email-hint" class="poll-hint">A verification code will be sent to this email address.</p>
                    @error('email') <p class="poll-error" role="alert">{{ $message }}</p> @enderror
                </div>

                <div class="poll-field">
                    <div id="poll-captcha-widget" tabindex="-1">
                        @include('partials.recaptcha')
                    </div>
                </div>
                @if (! config('koita.recaptcha.site_key'))
                    @error('g-recaptcha-response') <p class="poll-error" role="alert">{{ $message }}</p> @enderror
                @endif

                <input id="marketing-consent-value" type="hidden" name="marketing_consent" value="0">
                <label class="poll-consent">
                    <input id="marketing-consent" type="checkbox" name="marketing_consent" value="1" @checked(old('marketing_consent', false))>
                    <span>I agree to receive marketing communications, campaigns, and relevant updates from ILSS.</span>
                </label>
                @error('marketing_consent') <p class="poll-error" role="alert">{{ $message }}</p> @enderror

                <button class="poll-button poll-wide" type="submit">Submit</button>
            </form>
        </div>
    </main>
@endsection
