StudyPilot — {{ $heading }}
==================================================

Hi {{ $recipientName }},

{{ $intro }}

{{ $actionLabel }}:
{{ $actionUrl }}

Request details
@if(!empty($accountEmail))
- Account: {{ $accountEmail }}
@endif
- Valid for: {{ $expiryNote }}
@if(!empty($securityNote))
- Security: {{ $securityNote }}
@endif

{{ $outro }}

--
StudyPilot — Calm, structured study planning for students.
This is an automated account message; replies are not monitored.
