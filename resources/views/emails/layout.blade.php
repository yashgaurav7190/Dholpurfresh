{{-- Shared email frame. Tables + inline styles only: many mail apps drop <style> and modern CSS. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>@yield('title')</title>
    <style>
        @media only screen and (max-width: 600px) {
            .df-pad { padding-left: 24px !important; padding-right: 24px !important; }
            .df-code { font-size: 30px !important; letter-spacing: 6px !important; padding-left: 6px !important; }
        }
    </style>
</head>
<body style="margin:0; padding:0; background-color:#f3f4f9; -webkit-text-size-adjust:100%;">
    <div style="display:none; max-height:0; overflow:hidden; opacity:0;">@yield('preview')</div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f3f4f9" style="background-color:#f3f4f9;">
        <tr>
            <td align="center" style="padding:40px 12px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px; font-family:Poppins,'Segoe UI',Helvetica,Arial,sans-serif;">
                    <tr>
                        <td align="center" bgcolor="#2a3042" style="background-color:#2a3042; border-radius:12px 12px 0 0; padding:28px 24px;">
                            <span style="font-size:24px; font-weight:600; letter-spacing:0.3px; color:#ffffff;">Dholpur<span style="color:#8fa2f5;">Fresh</span></span>
                        </td>
                    </tr>
                    <tr><td height="4" bgcolor="#556ee6" style="background-color:#556ee6; height:4px; line-height:4px; font-size:0;">&nbsp;</td></tr>
                    <tr>
                        <td class="df-pad" bgcolor="#ffffff" style="background-color:#ffffff; border-radius:0 0 12px 12px; padding:40px 48px; color:#495057; font-size:15px; line-height:24px;">
                            @yield('content')
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding:24px 24px 0; color:#74788d; font-size:12px; line-height:19px;">
                            {{ config('dholpur.company_name') }}<br>
                            This is an automatic email, please do not reply.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
