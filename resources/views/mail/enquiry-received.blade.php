A new enquiry arrived from the ClearedToWork home page.

Name: {{ $enquiry->name }}
Company: {{ $enquiry->company }}
Email: {{ $enquiry->email }}
Came from: {{ $enquiry->source ?: 'Home page' }}

Message:
{{ $enquiry->message ?: 'No message was added.' }}
