{{-- Tabellen und Inline-Stile, weil Outlook und Gmail kaum anderes CSS verstehen. --}}
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>{{ $subject }}</title>
</head>
<body style="margin:0;padding:0;background:#F1F3F8;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#F1F3F8" style="font-family:Figtree,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1A1D29;">
    <tr>
        <td align="center" style="padding:32px 16px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:520px;">
                <tr>
                    <td style="padding:0 4px 20px;">
                        <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                            <tr>
                                <td><img src="{{ $message->embed(public_path('icons/logo-mail.png')) }}" width="32" height="32" alt="" style="display:block;border:0;"></td>
                                <td style="padding-left:12px;font-size:18px;font-weight:700;">{{ config('app.name') }}</td>
                            </tr>
                        </table>
                    </td>
                </tr>
                <tr>
                    <td bgcolor="#FFFFFF" style="background:#FFFFFF;border-radius:20px;padding:28px 24px;">
                        <p style="margin:0 0 6px;font-size:14px;font-weight:600;color:{{ $colors['accent'] }};">{{ $name }}</p>
                        <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                            <tr>
                                <td bgcolor="{{ $colors['bubble'] }}" style="background:{{ $colors['bubble'] }};color:{{ $colors['text'] }};border-radius:20px 20px 20px 6px;padding:16px 20px;font-size:20px;line-height:1.4;font-weight:600;">{{ $bubble }}</td>
                            </tr>
                        </table>
                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:24px 0;">
                            <tr>
                                <td bgcolor="{{ $colors['accent'] }}" style="background:{{ $colors['accent'] }};border-radius:14px;">
                                    <a href="{{ $actionUrl }}" style="display:inline-block;padding:14px 24px;font-size:16px;font-weight:700;color:#FFFFFF;text-decoration:none;">{{ $actionText }}</a>
                                </td>
                            </tr>
                        </table>
                        @foreach ($notes as $note)
                            <p style="margin:0 0 8px;font-size:15px;line-height:1.5;color:#596073;">{{ $note }}</p>
                        @endforeach
                    </td>
                </tr>
                <tr>
                    <td style="padding:20px 4px 0;font-size:13px;line-height:1.5;color:#596073;">
                        Falls der Button nicht geht, kopiere diesen Link in deinen Browser:<br>
                        <a href="{{ $actionUrl }}" style="color:#596073;word-break:break-all;">{{ $actionUrl }}</a>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
