@props(['url'])
<tr>
<td class="header" align="center">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="brand-band" align="center" bgcolor="#0b0b14" style="background-color:#0b0b14;padding:24px 0;">
<a href="{{ $url }}" style="display:inline-block;">
<img src="{{ rtrim(config('app.url'), '/') }}/images/ganho/logo-lettres-blanches-416w.png" width="180" height="51" alt="GANXÔ" title="GANXÔ" style="width:180px;height:auto;border:0;">
</a>
<p style="margin:8px 0 0;text-align:center;color:#b9b4d0;font-size:12px;letter-spacing:2px;text-transform:uppercase;font-weight:bold;">{{ $slot }}</p>
</td>
</tr>
<tr>
<td height="6" style="height:6px;line-height:6px;font-size:0;padding:0;">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation"><tr>
<td height="6" bgcolor="#5b2bb8" style="background:#5b2bb8;font-size:0;line-height:6px;">&nbsp;</td>
<td height="6" bgcolor="#2b33c9" style="background:#2b33c9;font-size:0;line-height:6px;">&nbsp;</td>
<td height="6" bgcolor="#0a66e8" style="background:#0a66e8;font-size:0;line-height:6px;">&nbsp;</td>
<td height="6" bgcolor="#0f8b6d" style="background:#0f8b6d;font-size:0;line-height:6px;">&nbsp;</td>
<td height="6" bgcolor="#3f9a1a" style="background:#3f9a1a;font-size:0;line-height:6px;">&nbsp;</td>
<td height="6" bgcolor="#ffbe05" style="background:#ffbe05;font-size:0;line-height:6px;">&nbsp;</td>
<td height="6" bgcolor="#f66100" style="background:#f66100;font-size:0;line-height:6px;">&nbsp;</td>
<td height="6" bgcolor="#e8381a" style="background:#e8381a;font-size:0;line-height:6px;">&nbsp;</td>
</tr></table>
</td>
</tr>
</table>
</td>
</tr>
