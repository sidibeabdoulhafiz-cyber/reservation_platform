@props(['url', 'banniere' => null])
<tr>
<td class="header">
<table class="inner-body" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation" style="border-radius:14px 14px 0 0;box-shadow:none;background:#0C4173;">
<tr>
<td class="header-cell">
<a href="{{ $url }}" style="display:inline-block;text-decoration:none;">
<img src="{{ asset('images/logo-email.png') }}" width="154" height="44" alt="CotaTrans" style="display:block;border:0;height:44px;width:154px;">
</a>
</td>
</tr>
@if ($banniere)
<tr>
<td style="padding:0;line-height:0;font-size:16px;text-align:center;color:#ffffff;">
<img src="{{ $banniere['url'] }}" width="570" alt="{{ $banniere['texte'] }}" style="display:block;border:0;width:100%;max-width:570px;height:auto;line-height:1.5;color:#ffffff;">
</td>
</tr>
@endif
</table>
</td>
</tr>
