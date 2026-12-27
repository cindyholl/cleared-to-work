You are invited to join {{ $invitation->company->name }} on ClearedToWork.

Open this private link to set your password and join:
{{ $acceptUrl }}

This link expires on {{ $invitation->expires_at->timezone(config('app.timezone'))->format('j F Y') }}.

If you were not expecting this invitation, you can ignore this email.
