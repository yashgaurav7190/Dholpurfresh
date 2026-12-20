@extends('emails.layout')

@section('title', $heading)
@section('preview', "Your code is valid for {$ttlMinutes} minutes.")

@section('content')
    <h1 style="margin:0 0 20px; font-size:22px; line-height:30px; font-weight:600; color:#2a3042;">{{ $heading }}</h1>
    <p style="margin:0 0 8px;">Hello {{ $name }},</p>
    <p style="margin:0 0 28px;">{{ $intro }}</p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
        <tr>
            <td align="center" bgcolor="#f1f3fd" style="background-color:#f1f3fd; border:1px solid #d9dffa; border-radius:10px; padding:24px 12px;">
                <div style="font-size:12px; line-height:18px; color:#74788d; margin-bottom:8px;">Your one-time code</div>
                <div class="df-code" style="font-family:Consolas,Menlo,'Courier New',monospace; font-size:38px; line-height:46px; font-weight:700; letter-spacing:10px; padding-left:10px; color:#3b53c4;">{{ $code }}</div>
                <div style="font-size:13px; line-height:20px; color:#74788d; margin-top:8px;">Valid for <strong style="color:#495057;">{{ $ttlMinutes }} minutes</strong></div>
            </td>
        </tr>
    </table>

    <p style="margin:28px 0 0; padding-top:24px; border-top:1px solid #eff2f7; font-size:13px; line-height:21px; color:#74788d;">
        <strong style="color:#495057;">Never share this code.</strong> DholpurFresh staff will not ask you for it. {{ $ignore }}
    </p>
@endsection
