<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Identity Review</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    @include('identity.partials.styles')
    @livewireStyles
</head>
<body>
    <livewire:identity-review :queue="$queue" :search="$search" />

    @livewireScripts
</body>
</html>
