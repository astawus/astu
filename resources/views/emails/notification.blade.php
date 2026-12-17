<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $mailSubject }}</title>
</head>
<body style="font-family: Arial, Helvetica, sans-serif; line-height: 1.5; color: #1f2937;">
    @if (! empty($schoolName))
        <p style="font-size: 13px; color: #6b7280; margin: 0 0 12px;">{{ $schoolName }}</p>
    @endif

    <h1 style="font-size: 18px; margin: 0 0 12px;">{{ $mailSubject }}</h1>

    <div style="white-space: pre-line;">{{ $mailBody }}</div>
</body>
</html>
