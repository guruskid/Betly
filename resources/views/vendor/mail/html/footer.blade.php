<tr>
<td>
<table class="footer" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation" style="width: 600px; margin: 0 auto;">
<tr>
<td align="center" style="padding: 26px 24px 4px;">
<p style="color: #78847b; font-size: 12px; line-height: 1.7; margin: 0 0 10px; text-align: center;">
You are receiving this email because this address is registered to a Betly account.
</p>
<p style="color: #78847b; font-size: 12px; line-height: 1.7; margin: 0 0 14px; text-align: center;">
<a href="{{ route('notification-preferences.edit') }}" style="color: #567061; text-decoration: underline;">Manage email preferences</a>
&nbsp;·&nbsp;
<a href="{{ route('notifications.index') }}" style="color: #567061; text-decoration: underline;">Notification inbox</a>
&nbsp;·&nbsp;
<a href="{{ route('home') }}" style="color: #567061; text-decoration: underline;">Open Betly</a>
</p>
<p class="legal" style="color: #8d998f; font-size: 11px; line-height: 1.7; margin: 0 0 10px; text-align: center;">
Betly is a football analytics service, not a bookmaker. Model probabilities are estimates, not guarantees.
Never stake money you cannot afford to lose. 18+ only. If gambling is affecting your life, stop and seek support.
</p>
<div class="legal" style="color: #8d998f; font-size: 11px; line-height: 1.7; margin: 0 0 18px; text-align: center;">
{{ Illuminate\Mail\Markdown::parse($slot) }}
</div>
</td>
</tr>
</table>
</td>
</tr>
