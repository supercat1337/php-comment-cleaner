if "%1"=="" (
    echo Usage: start.cmd filename.php
    echo.
    echo Example: start.cmd test.php
    goto :eof
)
php comment_cleaner.php %1