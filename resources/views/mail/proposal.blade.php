<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body style="margin:0;padding:0;background:#f3f5f4;color:#233831;font-family:Arial,Helvetica,sans-serif;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f3f5f4;">
        <tr>
            <td align="center" style="padding:28px 12px;">
                <!--[if mso]><table role="presentation" width="560" align="center" cellspacing="0" cellpadding="0"><tr><td><![endif]-->
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="table-layout:fixed;max-width:560px;background:#ffffff;border:1px solid #dfe7e3;border-top:4px solid {{ $branding['color'] }};border-radius:8px;">
                    <tr>
                        <td style="padding:30px 28px 23px;border-bottom:1px solid #edf1ef;">
                            @if($logo)
                                <img src="{{ $message->embedData($logo['contents'], $logo['name'], $logo['mime']) }}"
                                    width="{{ $logo['width'] }}" height="{{ $logo['height'] }}" alt="{{ $branding['company'] }}"
                                    style="display:block;border:0;color:#233831;font-size:15px;">
                            @else
                                <p style="margin:0;font-size:19px;line-height:26px;font-weight:bold;">{{ $branding['company'] }}</p>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px;">
                            <p style="margin:0 0 24px;font-size:16px;line-height:26px;overflow-wrap:break-word;word-break:break-word;">{!! nl2br(e($body), false) !!}</p>
                            <table role="presentation" cellspacing="0" cellpadding="0">
                                <tr>
                                    <td bgcolor="#173e34" style="border-radius:5px;mso-padding-alt:13px 22px;">
                                        <a href="{{ $link }}" style="display:inline-block;padding:13px 22px;color:#ffffff;font-size:15px;line-height:20px;font-weight:bold;text-decoration:none;mso-padding-alt:0;">{{ $action }}</a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 28px;border-top:1px solid #edf1ef;color:#53675d;font-size:12px;line-height:19px;">
                            Persönlicher Dokumentlink · {{ $number }}
                        </td>
                    </tr>
                </table>
                <!--[if mso]></td></tr></table><![endif]-->
            </td>
        </tr>
    </table>
</body>
</html>
