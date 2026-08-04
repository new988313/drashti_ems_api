<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Happy Birthday!</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 0;
            background-image: url('https://img.freepik.com/free-photo/flat-lay-composition-wrapped-presents-with-copy-space_23-2148767640.jpg?t=st=1709787568~exp=1709791168~hmac=61fcab809a877601220bad5bb7b8f3881936449ba51fa1f5c213c18f49a39e69&w=1380'); 
            background-size: cover;
            background-repeat: no-repeat;
            background-position: center;
        }
        .container {
            max-width: 400px;
            margin: 40px auto;
            padding: 20px;
            background: transperent; 
            border-radius: 5px;
        }
        h1 {
            color: #333;
            text-align: center;
        }
        p {
            color: #666;
            font-size: 16px;
            line-height: 1.6;
        } 
        .message {
            margin-top: 20px;
        }
        .footer {
            margin-top: 20px;
            text-align: center;
            color: #999;
        }
    </style>
</head>
<body>
<div class="container">
        <h1>🎉 Happy Birthday! 🎉</h1>
        <p>Dear All,</p>
        <div class="message">
            <p>Today is <strong>{{ $firstName }}</strong>'s birthday! Let's wish them a fantastic day filled with joy and happiness.</p>
            <p>May this special day bring you lots of love, laughter, and unforgettable moments!</p>
        </div>
        <div class="footer">
            <p>Best wishes, <br>Drashti Communication.</p>
        </div>
    </div>
</body>
</html>