@props(['url'])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
@if ($mark = settings()->assetUrl('mark'))
<img src="{{ $mark }}" class="logo" width="48" height="48" alt="">
@endif
{!! $slot !!}
</a>
</td>
</tr>
