@component('mail::layout')
{{-- Header --}}
@slot('header')
@component('mail::header', ['url' => config('app.url')])
<span style="font-size: 24px; font-weight: bold; color: #1b6e95;">Leave Request Status Update</span>
@endcomponent
@endslot

{{-- Body --}}
<p style="font-size: 16px; line-height: 1.5; color: #333;">
    Dear Sir/Madam,
</p>

<p style="font-size: 16px; line-height: 1.5; color: #333;">
    We would like to inform you that the status of your leave request has been updated. Please find the details below:
</p>

<table style="width: 100%; border-collapse: collapse; margin-top: 20px; color: #333;">
    <tr style="background-color: #f5f5f5;">
        <td style="padding: 8px; border: 1px solid #ddd; font-weight: bold;">Employee Name</td>
        <td style="padding: 8px; border: 1px solid #ddd;">{{ $userName }}</td>
    </tr>
    <tr>
        <td style="padding: 8px; border: 1px solid #ddd; font-weight: bold;">Leave Status</td>
        <td style="padding: 8px; border: 1px solid #ddd;">{{ $leaveStatus }}</td>
    </tr>
    @if($leaveStatus == 'Declined')
    <tr style="background-color: #f5f5f5;">
        <td style="padding: 8px; border: 1px solid #ddd; font-weight: bold;">Reason for Decline</td>
        <td style="padding: 8px; border: 1px solid #ddd;">{{ $cancel_reason }}</td>
    </tr>
    @endif
    @if($leaveStatus == 'Cancelled')
    <tr style="background-color: #f5f5f5;">
        <td style="padding: 8px; border: 1px solid #ddd; font-weight: bold;">Reason for Cancellation</td>
        <td style="padding: 8px; border: 1px solid #ddd;">{{ $c_reason }}</td>
    </tr>
    @endif
    <tr>
        <td style="padding: 8px; border: 1px solid #ddd; font-weight: bold;">Number of Days</td>
        <td style="padding: 8px; border: 1px solid #ddd;">{{ $noOfDays }}</td>
    </tr>
    <tr style="background-color: #f5f5f5;">
        <td style="padding: 8px; border: 1px solid #ddd; font-weight: bold;">Leave Type</td>
        <td style="padding: 8px; border: 1px solid #ddd;">{{ $leaveType }}</td>
    </tr>
    <tr>
        <td style="padding: 8px; border: 1px solid #ddd; font-weight: bold;">Date Range</td>
        <td style="padding: 8px; border: 1px solid #ddd;">{{ $dateRange }}</td>
    </tr>
</table>

<p style="font-size: 16px; line-height: 1.5; margin-top: 20px; color: #333;">
    Thank you for your attention.
</p>

<p style="font-size: 16px; line-height: 1.5; color: #333;">
    Best regards,<br>
    Drashti Communication.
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