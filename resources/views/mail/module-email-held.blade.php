{{ $learnerName }} finished Module {{ $pack }} and signed the policy for {{ $companyName }}.

The congratulations email is waiting because these company details are empty:
@foreach ($missing as $field)
- {{ $field }}
@endforeach

Add them on the company details page. The email will go out after they are saved.
