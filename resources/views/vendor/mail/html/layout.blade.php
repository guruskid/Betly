<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<title>{{ config('app.name') }}</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<style>
@media only screen and (max-width: 620px) {
    .container,
    .inner-body,
    .footer {
        width: 100% !important;
    }

    .content-cell {
        padding: 30px 24px !important;
    }

    .header-cell {
        padding: 22px 24px !important;
    }
}

@media only screen and (max-width: 500px) {
    .button {
        width: 100% !important;
    }
}
</style>
{!! $head ?? '' !!}
</head>
<body style="margin: 0; padding: 0; width: 100% !important; background-color: #eef2ed; color: #4c5a51; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;">
<span style="display: none; font-size: 1px; line-height: 1px; max-height: 0; max-width: 0; opacity: 0; overflow: hidden;">Football intelligence, not guesswork — your latest update from Betly.</span>

<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation" style="background-color: #eef2ed;">
<tr>
<td align="center" style="padding: 28px 12px;">
<table class="container" width="600" cellpadding="0" cellspacing="0" role="presentation" style="width: 600px; margin: 0 auto;">
{!! $header ?? '' !!}

<!-- Email Body -->
<tr>
<td class="body" width="100%" cellpadding="0" cellspacing="0" style="background-color: #ffffff;">
<table class="inner-body" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation" style="width: 600px; margin: 0 auto; background-color: #ffffff; border: 1px solid #dbe4dc; border-top: 0; border-radius: 0 0 16px 16px;">
<!-- Body content -->
<tr>
<td class="content-cell" style="padding: 38px 42px;">
{!! Illuminate\Mail\Markdown::parse($slot) !!}

{!! $subcopy ?? '' !!}
</td>
</tr>
</table>
</td>
</tr>

{!! $footer ?? '' !!}
</table>
</td>
</tr>
</table>
</body>
</html>
