@extends('layouts.provider', ['feature' => 'provider-availability'])
@section('title', 'Working schedule')
@section('content')
<section class="provider-welcome"><div><span class="eyebrow">YOUR DECLARED HOURS</span><h1>Working schedule</h1><p>Set your usual working times in Bangladesh local time (Asia/Dhaka). This is self-declared and can change; it does not reserve a slot or guarantee that you can accept a request.</p></div></section>
<form method="post" action="{{ route('provider.availability.update') }}" class="provider-panel availability-form">
    @csrf @method('PUT')
    <h2>Weekly hours</h2>
    <p>Enter one interval per line as HH:MM-HH:MM, such as 09:00-12:00. Use 24-hour time. You may enter several non-overlapping intervals; leave a day blank when you do not work. Intervals must start and end on the same day.</p>
    <div class="availability-week">
    @foreach($weekdays as $number => $day)
        @php($value = old('weekly.'.$number, $weekly[$number]))
        <label for="weekday-{{ $number }}">{{ $day }}
            <textarea id="weekday-{{ $number }}" name="weekly[{{ $number }}]" rows="3" maxlength="600" placeholder="09:00-12:00&#10;13:00-17:00">{{ is_string($value) ? $value : '' }}</textarea>
        </label>
    @endforeach
    </div>
    <label for="unavailable-dates">Unavailable dates (full day)
        @php($dateValue = old('unavailable_dates', $unavailableDates))
        <textarea id="unavailable-dates" name="unavailable_dates" rows="4" maxlength="1100" placeholder="2027-01-15&#10;2027-01-16">{{ is_string($dateValue) ? $dateValue : '' }}</textarea>
    </label>
    <p>Enter one YYYY-MM-DD date per line. An unavailable date overrides your usual weekly hours for that entire day. Delete a date to restore the weekly pattern.</p>
    <button class="button button-primary" type="submit">Save working schedule</button>
</form>
@endsection
