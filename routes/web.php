<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Redirect direct web verification links into the SPA verifier with all query parameters preserved
Route::get('/email/verify/{id}/{hash}', function (Request $request, string $id, string $hash) {
    $params = array_filter([
        'id' => $id,
        'hash' => $hash,
        'expires' => $request->query('expires'),
        'signature' => $request->query('signature'),
    ], fn ($v) => $v !== null && $v !== '');

    return redirect('/verify-email?'.http_build_query($params));
});

// Serve the Vue SPA while letting missing build files return a 404.
Route::get('/{any?}', function () {
    return view('app');
})->where('any', '^(?!api(?:/|$)|up(?:/|$)|build(?:/|$)).*$');
