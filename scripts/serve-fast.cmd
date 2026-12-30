@echo off
rem Runs SparesPro quickly on Windows, for a demonstration or one shop computer.
rem   scripts\serve-fast.cmd 8002
rem "php artisan serve" looks at some 1 150 program files again at every click, which takes most of a second
rem in a OneDrive folder. This keeps them in memory. After an update of the program: close it and start it again.
setlocal
set PORT=%1
if "%PORT%"=="" set PORT=8002
cd /d "%~dp0..\public"
echo SparesPro: http://localhost:%PORT%   (close this window to stop it)
rem Its own memory: PHP on Windows shares it between servers, and one still running would hand over old program files.
php -d opcache.cache_id=sparespro-%PORT%-%RANDOM%%RANDOM% -d opcache.enable=1 -d opcache.enable_cli=1 -d opcache.validate_timestamps=0 -d opcache.enable_file_override=1 -d opcache.memory_consumption=256 -d opcache.interned_strings_buffer=32 -d opcache.max_accelerated_files=30000 -d realpath_cache_ttl=3600 -S 127.0.0.1:%PORT% ..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php
