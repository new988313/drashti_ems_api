@component('mail::layout')
{{-- Header --}}
@slot('header')
@component('mail::header', ['url' => config('app.url')])
<span style="font-size: 24px; font-weight: bold; color: #1b6e95;">Leave Application Details</span>
@endcomponent
@endslot

{{-- Body --}}
<p style="font-size: 16px; line-height: 1.5; color: #333;">
    Dear Sir/Madam,
</p>

<p style="font-size: 16px; line-height: 1.5; color: #333;">
    I have applied for a leave application. Please find the leave details below and kindly approve my leave application.
</p>

<table style="width: 100%; border-collapse: collapse; margin-top: 20px; color: #333;">
    <tr style="background-color: #f5f5f5;">
        <td style="padding: 8px; border: 1px solid #ddd; font-weight: bold;">Leave Type</td>
        <td style="padding: 8px; border: 1px solid #ddd;">{{ $leaveType }}</td>
    </tr>
    <tr>
        <td style="padding: 8px; border: 1px solid #ddd; font-weight: bold;">Dates</td>
        <td style="padding: 8px; border: 1px solid #ddd;">{{ $dateRange }}</td>
    </tr>
    <tr style="background-color: #f5f5f5;">
        <td style="padding: 8px; border: 1px solid #ddd; font-weight: bold;">Number of Days</td>
        <td style="padding: 8px; border: 1px solid #ddd;">{{ (isset($noOfDays) && $noOfDays > 0) ? $noOfDays : '-' }}</td>
    </tr>
    <tr>
        <td style="padding: 8px; border: 1px solid #ddd; font-weight: bold;">Reason</td>
        <td style="padding: 8px; border: 1px solid #ddd;">{{ $leaveMessage }}</td>
    </tr>
</table>

<p style="font-size: 16px; line-height: 1.5; margin-top: 20px; color: #333;">
    Waiting for your reply.
</p>

<p style="font-size: 16px; line-height: 1.5; color: #333;">
    Thanks & regards,<br>
    {{ $userName }}
</p>

{{-- Subcopy --}}
@isset($subcopy)
@slot('subcopy')
@component('mail::subcopy')
{{ $subcopy }}
@endcomponent
@endslot
@endisset

{{-- Footer --}}
@slot('footer')
@component('mail::footer')
<span style="color: #000;">© {{ date('Y') }} Drashti Communication. @lang('All rights reserved.')</span>
@endcomponent
@endslot
@endcomponent 