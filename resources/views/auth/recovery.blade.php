<!doctype html>
<html lang="id" data-theme="dark">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Verifikasi · Cafe Terassadulur</title>
    @vite(['resources/css/app.css'])
    <style>
        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            background: #17110C;
            color: #F6EEE4;
            font: 400 16px/1.5 "Plus Jakarta Sans", Inter, system-ui, sans-serif;
            padding: 16px
        }

        .box {
            width: 100%;
            max-width: 400px;
            background: #231A13;
            border: 1px solid #43342A;
            border-radius: 20px;
            padding: 28px;
            box-shadow: 0 12px 32px rgba(0, 0, 0, .6)
        }

        h1 {
            margin: 0 0 4px;
            font-size: 22px
        }

        p.sm {
            color: #C9B9A8;
            margin: 0 0 20px;
            font-size: 14px
        }

        label {
            display: block;
            font-weight: 600;
            margin: 12px 0 4px;
            font-size: 14px
        }

        input {
            width: 100%;
            min-height: 48px;
            border-radius: 12px;
            border: 1px solid #43342A;
            background: #120D09;
            padding: 0 14px;
            color: #F6EEE4;
            font: inherit;
            box-sizing: border-box
        }

        input:focus {
            outline: 2px solid #EBC79B;
            outline-offset: 2px
        }

        button {
            width: 100%;
            min-height: 48px;
            border-radius: 12px;
            border: 0;
            background: #D2823D;
            color: #1A110A;
            font-weight: 800;
            font-size: 16px;
            margin-top: 18px;
            cursor: pointer
        }

        .qr { background: #fff; border-radius: 12px; padding: 8px; text-align: center; }
        code { word-break: break-all; }

        .err {
            color: #FF8070;
            font-size: 14px;
            margin-top: 8px
        }
    </style>
</head>

<body>
    <div class="box">
        <h1>Simpan kode cadangan</h1>
        <p class="sm">Hanya tampil sekali. Tulis di kertas. Tiap kode bisa dipakai 1x kalau HP hilang.</p>
        @foreach ($codes as $c)
            <div><code>{{ $c }}</code></div>
        @endforeach
        <p class="sm" style="margin-top:16px"><a href="{{ url('/admin/dashboard') }}" style="color:#EBC79B">Sudah disimpan, masuk ke dashboard</a></p>
    </div>
</body>

</html>
