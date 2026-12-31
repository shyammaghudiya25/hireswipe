#!/bin/sh
# Run Hireswipe on Mac or Linux:  sh start.sh   (MySQL must already be running)
cd "$(dirname "$0")" || exit 1
echo "Open http://localhost:8000/check.php   (Ctrl+C to stop)"
exec php -S localhost:8000
