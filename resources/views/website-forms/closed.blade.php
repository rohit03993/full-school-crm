<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Registration is not open — {{ $school }}</title>
    <style>
        body { margin: 0; font-family: "Segoe UI", sans-serif; background: #f4f7fb; color: #142033; }
        main { max-width: 28rem; margin: 2.5rem auto; padding: 1.4rem 1.25rem; background: #fff; border: 1px solid #d9e2ef; border-radius: 12px; }
        .school { margin: 0; color: #5c6b82; font-size: 0.82rem; font-weight: 700; letter-spacing: 0.04em; text-transform: uppercase; }
        h1 { margin: 0.35rem 0 0.4rem; font-size: 1.45rem; }
        p { margin: 0; color: #3d4d63; line-height: 1.45; }
    </style>
</head>
<body>
<main>
    <p class="school">{{ $school }}</p>
    <h1>Registration is not open</h1>
    <p>This form is not accepting registrations right now. Please contact the school.</p>
</main>
</body>
</html>
