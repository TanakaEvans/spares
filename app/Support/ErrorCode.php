<?php

namespace App\Support;

/** A short code on the error page and in the log, so a person can read it to us over the phone. */
class ErrorCode
{
    public static function current(): string
    {
        $request = request();
        if (! $request->attributes->has('error_code')) {
            $letters = 'ABCDEFGHJKLMNPQRTUVWXYZ2346789'; // none that look alike
            $code = implode('', array_map(fn () => $letters[random_int(0, strlen($letters) - 1)], range(1, 6)));
            $request->attributes->set('error_code', substr($code, 0, 3).'-'.substr($code, 3));
        }

        return $request->attributes->get('error_code');
    }
}
