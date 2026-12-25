<!DOCTYPE html>
<html lang="en" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="color-scheme" content="light dark">
    <meta name="supported-color-schemes" content="light dark">
    <title>{{ $subjectLine }}</title>
    <!--[if mso]>
    <noscript>
        <xml>
            <o:OfficeDocumentSettings>
                <o:PixelsPerInch>96</o:PixelsPerInch>
            </o:OfficeDocumentSettings>
        </xml>
    </noscript>
    <![endif]-->
    <style>
        :root {
            color-scheme: light dark;
            supported-color-schemes: light dark;
        }
        body, table, td, a {
            -webkit-text-size-adjust: 100%;
            -ms-text-size-adjust: 100%;
        }
        table, td {
            mso-table-lspace: 0pt;
            mso-table-rspace: 0pt;
        }
        a[x-apple-data-detectors] {
            color: inherit !important;
            text-decoration: none !important;
        }
        @media only screen and (max-width: 600px) {
            .email-outer {
                padding: 20px 12px !important;
            }
            .email-header,
            .email-body,
            .email-fallback {
                padding-left: 22px !important;
                padding-right: 22px !important;
            }
            .email-heading {
                font-size: 22px !important;
            }
            .cta-btn {
                display: block !important;
                text-align: center !important;
            }
        }
        @media (prefers-color-scheme: dark) {
            .email-bg {
                background-color: #0F1614 !important;
            }
            .email-card {
                background-color: #17221E !important;
                border-color: #273932 !important;
            }
            .email-header {
                background-color: #123D31 !important;
            }
            .email-heading,
            .email-strong {
                color: #EEF3EF !important;
            }
            .email-text {
                color: #C3D2CA !important;
            }
            .email-muted {
                color: #8EA399 !important;
            }
            .email-callout {
                background-color: #1D2B26 !important;
                border-color: #2A3F37 !important;
            }
            .email-fallback {
                background-color: #131D19 !important;
                border-color: #25362F !important;
            }
            .email-link {
                color: #7CC49E !important;
            }
            .cta-cell,
            .cta-btn {
                background-color: #2A7D64 !important;
                border-color: #2A7D64 !important;
                color: #FFFFFF !important;
            }
        }
    </style>
</head>
<body class="email-bg" style="margin:0;padding:0;width:100%;background-color:#E8F0EA;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#162922;">
    <!-- Hidden inbox preheader text -->
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;mso-hide:all;font-size:1px;line-height:1px;color:#E8F0EA;">
        {{ $preheader ?? $intro }}&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;
    </div>

    <table role="presentation" class="email-bg" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#E8F0EA;">
        <tr>
            <td align="center" class="email-outer" style="padding:36px 16px 40px;">
                <table role="presentation" class="email-card" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;background-color:#FCFBF8;border:1px solid #D3E1D8;border-radius:18px;overflow:hidden;box-shadow:0 10px 30px rgba(22,41,34,0.06);">
                    <!-- Signature Botanical Forest Header -->
                    <tr>
                        <td class="email-header" style="background-color:#175947;padding:24px 36px;border-bottom:3px solid #75B99A;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td valign="middle">
                                        <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                            <tr>
                                                <td width="34" height="34" align="center" valign="middle" style="width:34px;height:34px;border-radius:9px;background-color:#23735C;border:1px solid #4A987C;font-family:Georgia,'Times New Roman',serif;font-size:19px;font-weight:700;line-height:34px;color:#FCFBF8;">
                                                    S
                                                </td>
                                                <td style="padding-left:11px;">
                                                    <div style="font-size:17px;font-weight:700;letter-spacing:-0.02em;color:#FCFBF8;line-height:1.15;">
                                                        StudyPilot
                                                    </div>
                                                    <div style="font-size:11.5px;color:#B8DCC8;line-height:1.25;margin-top:2px;">
                                                        Smart Student Productivity
                                                    </div>
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                    <td align="right" valign="middle" style="font-size:12px;font-weight:500;color:#CBE6D7;white-space:nowrap;">
                                        {{ $category ?? 'Account notice' }}
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Editorial Stationery Body -->
                    <tr>
                        <td class="email-body" style="padding:36px 36px 30px;">
                            <h1 class="email-heading" style="margin:0 0 16px;font-size:24px;line-height:1.25;font-weight:700;letter-spacing:-0.02em;color:#162922;">
                                {{ $heading }}
                            </h1>

                            <p class="email-text" style="margin:0 0 12px;font-size:15px;line-height:1.65;color:#3E544B;">
                                Hi {{ $recipientName }},
                            </p>

                            <p class="email-text" style="margin:0 0 26px;font-size:15px;line-height:1.65;color:#3E544B;">
                                {{ $intro }}
                            </p>

                            <!-- Bulletproof Forest CTA Button -->
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 28px;">
                                <tr>
                                    <td class="cta-cell" align="center" bgcolor="#1F634F" style="border-radius:11px;background-color:#1F634F;border:1px solid #184F3F;">
                                        <!--[if mso]>
                                        <v:roundrect xmlns:v="urn:schemas-microsoft-com:vml" xmlns:w="urn:schemas-microsoft-com:office:word" href="{{ $actionUrl }}" style="height:46px;v-text-anchor:middle;width:220px;" arcsize="24%" strokecolor="#184F3F" fillcolor="#1F634F">
                                            <w:anchorlock/>
                                            <center style="color:#FFFFFF;font-family:Segoe UI,Arial,sans-serif;font-size:15px;font-weight:bold;">{{ $actionLabel }}</center>
                                        </v:roundrect>
                                        <![endif]-->
                                        <!--[if !mso]><!-- -->
                                        <a href="{{ $actionUrl }}" target="_blank" rel="noopener" class="cta-btn" style="display:inline-block;padding:13px 28px;font-size:15px;font-weight:600;line-height:1.2;color:#FFFFFF;text-decoration:none;border-radius:11px;background-color:#1F634F;">
                                            {{ $actionLabel }}
                                        </a>
                                        <!--<![endif]-->
                                    </td>
                                </tr>
                            </table>

                            <!-- Warm Academic Security Details Box -->
                            <table role="presentation" class="email-callout" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F4EFE4;border:1px solid #E3DDD0;border-left:3px solid #75B99A;border-radius:10px;margin:0 0 22px;">
                                <tr>
                                    <td style="padding:15px 18px;">
                                        <div class="email-strong" style="font-size:12.5px;font-weight:700;color:#162922;margin:0 0 6px;">
                                            Request details
                                        </div>
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="font-size:13px;line-height:1.55;">
                                            @if(!empty($accountEmail))
                                            <tr>
                                                <td class="email-muted" width="84" valign="top" style="color:#62786F;padding:2px 0;">Account</td>
                                                <td class="email-strong" valign="top" style="color:#162922;font-weight:600;padding:2px 0;">{{ $accountEmail }}</td>
                                            </tr>
                                            @endif
                                            <tr>
                                                <td class="email-muted" width="84" valign="top" style="color:#62786F;padding:2px 0;">Valid for</td>
                                                <td class="email-text" valign="top" style="color:#3E544B;padding:2px 0;">{{ $expiryNote }}</td>
                                            </tr>
                                            @if(!empty($securityNote))
                                            <tr>
                                                <td class="email-muted" width="84" valign="top" style="color:#62786F;padding:2px 0;">Security</td>
                                                <td class="email-text" valign="top" style="color:#3E544B;padding:2px 0;">{{ $securityNote }}</td>
                                            </tr>
                                            @endif
                                        </table>
                                    </td>
                                </tr>
                            </table>

                            <p class="email-muted" style="margin:0;font-size:13.5px;line-height:1.6;color:#62786F;">
                                {{ $outro }}
                            </p>
                        </td>
                    </tr>

                    <!-- Copy-Paste Link Fallback Band -->
                    <tr>
                        <td class="email-fallback" style="background-color:#F5F1E7;border-top:1px solid #E2EBE5;padding:20px 36px 24px;">
                            <p class="email-muted" style="margin:0 0 7px;font-size:12px;line-height:1.5;color:#62786F;">
                                Having trouble with the button? Copy and paste this link into your browser:
                            </p>
                            <p style="margin:0;font-size:12px;line-height:1.55;word-break:break-all;">
                                <a href="{{ $actionUrl }}" target="_blank" rel="noopener" class="email-link" style="color:#1F634F;text-decoration:underline;">{{ $actionUrl }}</a>
                            </p>
                        </td>
                    </tr>
                </table>

                <!-- Quiet Footer -->
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;">
                    <tr>
                        <td align="center" style="padding:18px 16px 0;font-size:12px;line-height:1.6;color:#62786F;" class="email-muted">
                            StudyPilot &mdash; Calm, structured study planning for students.<br>
                            This is an automated account message; replies to this address are not monitored.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
