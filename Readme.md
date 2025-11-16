# PHP EXE Builder (Apache 2.4.57 + PHP 8.2)

This project builds a Windows installer that installs:
- Portable Apache 2.4.57
- Portable PHP 8.2
- Your encoded PHP app (encoded via app-src/encoder.php)
- Configures DB settings (installer asks for MySQL credentials)

## Quick steps

1. Download portable Apache 2.4.57 and place into `resources/portable-apache`
2. Download portable PHP 8.2 and place into `resources/portable-php`
   - Ensure `php.exe` and `php-cgi.exe` are present and `ext` folder contains required DLLs
3. (Optional) Edit `resources/portable-apache/conf/httpd.conf` if needed
4. Encode your PHP project:

Or use the GUI: `electron-gui` to build the staging and run `build.ps1`.
5. Run the build script:
6. Test the installer on a clean Windows VM.

## Notes
- You must have NSIS installed (makensis.exe).
- The encoder is a deterrent — not an absolute protection.
- The installer writes DB credentials into `config/db.php` — ensure your app reads from that path.
