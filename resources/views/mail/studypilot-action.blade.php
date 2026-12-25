<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $subjectLine }}</title>
</head>
<body style="margin:0;padding:0;background-color:#EAF2EC;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#162922;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#EAF2EC;padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background-color:#FCFBF8;border:1px solid #D7E3DC;border-radius:16px;overflow:hidden;">
                    <tr>
                        <td style="padding:24px 28px 16px;border-bottom:1px solid #E6EFE9;">
                            <div style="font-size:18px;font-weight:700;letter-spacing:-0.02em;color:#226853;">StudyPilot</div>
                            <div style="font-size:12px;color:#657C73;margin-top:2px;">Smart Student Productivity System</div>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px;">
                            <h1 style="margin:0 0 12px;font-size:20px;line-height:1.3;font-weight:700;color:#162922;">{{ $heading }}</h1>
                            <p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#435A51;">Hi {{ $recipientName }},</p>
                            <p style="margin:0 0 22px;font-size:14px;line-height:1.6;color:#435A51;">{{ $intro }}</p>

                            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 22px;">
                                <tr>
                                    <td align="center" style="border-radius:10px;background-color:#226853;">
                                        <a href="{{ $actionUrl }}" target="_blank" rel="noopener" style="display:inline-block;padding:12px 24px;font-size:14px;font-weight:600;color:#FFFFFF;text-decoration:none;border-radius:10px;">
                                            {{ $actionLabel }}
                                        </a>
                                    </td>
                                </tr>
                            </table>

                            <p style="margin:0 0 10px;font-size:13px;line-height:1.6;color:#435A51;">{{ $expiryNote }}</p>
                            <p style="margin:0;font-size:13px;line-height:1.6;color:#657C73;">{{ $outro }}</p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:18px 28px 24px;background-color:#F5F0E5;border-top:1px solid #E6EFE9;">
                            <p style="margin:0 0 6px;font-size:11px;line-height:1.5;color:#657C73;">
                                If the button doesn’t work, copy and paste this link into your browser:
                            </p>
                            <p style="margin:0;font-size:11px;line-height:1.5;word-break:break-all;color:#226853;">
                                {{ $actionUrl }}
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
