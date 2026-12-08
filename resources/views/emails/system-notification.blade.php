<!doctype html><html><body style="margin:0;background:#f3f6fb;font-family:Arial,sans-serif;color:#172033">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:32px 12px">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;background:#fff;border-radius:14px;overflow:hidden;box-shadow:0 8px 28px rgba(20,35,70,.10)">
<tr><td style="padding:26px 32px;background:linear-gradient(135deg,#123b72,#1677d2);color:#fff"><div style="font-size:12px;letter-spacing:2px;text-transform:uppercase;opacity:.8">{{ config('app.name') }}</div><h1 style="margin:8px 0 0;font-size:24px">{{ $notificationTitle }}</h1></td></tr>
<tr><td style="padding:30px 32px"><p style="margin:0;font-size:16px;line-height:1.65">{{ $notificationMessage }}</p>
@if($notificationData)<div style="margin-top:24px;padding:16px;background:#f7f9fc;border-left:4px solid #1677d2;border-radius:6px"><strong>Details</strong><table style="margin-top:8px;width:100%;font-size:13px">@foreach($notificationData as $key=>$value)<tr><td style="padding:4px;color:#68738a">{{ ucwords(str_replace('_',' ',$key)) }}</td><td style="padding:4px;text-align:right">{{ is_scalar($value) ? $value : json_encode($value) }}</td></tr>@endforeach</table></div>@endif
<p style="margin:28px 0 0;color:#7a8498;font-size:12px">This is an automated alert. Please open the application for the latest details.</p></td></tr>
</table></td></tr></table></body></html>
