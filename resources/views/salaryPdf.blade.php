<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Laravel 7 PDF Example</title>
    <link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.0/css/bootstrap.min.css">
    <link href="{{ asset('css/app.css') }}" rel="stylesheet" type="text/css" />
</head>

<body>
    <div class="container mt-5">
        <h1 class="text-center mb-3">Drashti Communication</h1>
        <h2 class="text-center mt-4 mb-3">Salary-Slip</h2>
        <hr class="w-100 h-2" style="background-color: black">
        <h5>Phone : +91 8888888888</h5>
        <h5>Email : dcwork20@gmail.com</h5>
        <h4 class="mt-4 w-100 h-10 pl-3 pt-1 pb-1" style="background-color: lightgray; color: black">Employee Details</h4>
        <div class="mt-2 mb-2">
            <h5>Employee Name : {{$user->firstName}} {{$user->lastName}}</h5>
            <h5>Month-Year : {{$month}}-{{$year}}</h5>
        </div>
        <h4 class="mt-4 w-100 h-10 pl-3 pt-1 pb-1" style="background-color: lightgray; color: black">Attended Details</h4>
        <div class="mb-5">
            <h5>Working Days : {{$totalWorkingDays}}</h5>
            <h5>Free Leave : {{$totalFreeLeaveDays}}</h5>
            <h5>Paid Leave : {{$totalPaidLeaveDays}}</h5>
            <h5>Attended Days : {{$totalAttendedDays}}</h5>

        </div>

        <table class="table table-bordered mb-5">
            <thead>
                <tr class="table-primary">
                    <th scope="col">Employee Name</th>
                    <th scope="col">Basic Salary</th>
                    <th scope="col">DA</th>
                    <th scope="col">HRA</th>
                    <th scope="col">CA</th>
                    <th scope="col">PF</th>
                    <th scope="col">Tax</th>
                    <th scope="col">Net Salary</th>
                    {{-- <th scope="col">CA</th>
                    <th scope="col">CA</th> --}}
                </tr>
            </thead>
            <tbody>
                {{-- {{dd($salarySlip)}} --}}
                @foreach($salarySlip as $values)
                <tr>
                    {{-- {{dd($values->netSalarys)}} --}}
                    <th scope="row">{{$user->firstName}} {{$user->lastName}}</th>
                    <td>Rs. {{ $values->BasicSalary }}</td>
                    <td>Rs. {{ $values->DA }}</td>
                    <td>Rs. {{ $values->HRA }}</td>
                    <td>Rs. {{ $values->CA }}</td>
                    <td>Rs. {{ $values->PF }}</td>
                    <td>Rs. {{ $values->Tax }}</td>
                    <td>Rs. {{ $values->netSalary }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>

    </div>

    <script src="{{ asset('js/app.js') }}" type="text/js"></script>
</body>

</html>