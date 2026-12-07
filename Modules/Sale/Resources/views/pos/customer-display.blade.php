<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Màn hình khách hàng — {{ $storeName }}</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#090d16">
    <link rel="icon" href="{{ asset('images/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/pwa/apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ route('pwa.manifest', [], false) }}">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.5.0/font/bootstrap-icons.css">
    @vite(['resources/sass/app.scss', 'resources/js/app.js'])
</head>
<body class="nd-customer-display-body">
    <div id="app" class="nd-customer-display-mount">
        <customer-display-app
            store-name="{{ $storeName }}"
            :vietqr-config='@json($vietqrConfig ?? [])'
        ></customer-display-app>
    </div>
</body>
</html>
