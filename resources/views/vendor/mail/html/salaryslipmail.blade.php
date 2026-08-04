<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Salary Slip</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            padding: 20px;
            background-color: #f0f2f5;
            color: #333;
        }
        .container {
            max-width: 600px;
            margin: auto;
            background: #ffffff;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }
        h1 {
            color: #007bff;
            border-bottom: 2px solid #007bff;
            padding-bottom: 10px;
        }
        p {
            line-height: 1.6;
            margin: 15px 0;
        }
        .footer {
            margin-top: 30px;
            font-size: 0.9em;
            color: #555;
        }
        .highlight {
            color: #28a745;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Salary Slip</h1>
        <p>Dear <span class="highlight">{{ $user->firstName }}</span>,</p>
        <p>Your salary slip for the month of <span class="highlight">{{ $monthYear }}</span> has been generated and is attached with this email. Please find your salary slip attached.</p>
        <p>If you have any queries regarding your salary slip, please feel free to contact the HR department.</p>
        <p>Thank you for your hard work and dedication.</p>
        <div class="footer">
            <p>Best Regards,<br>Drashti Communication.</p>
        </div>
    </div>
</body>
</html>
