<?php
// snowglasstv.com/tv : short address for the Downloader app on a TV. Sends the latest Snowglass TV app (APK).
header('Cache-Control: no-store');
header('Location: https://raw.githubusercontent.com/OutlandishDal/Snowglass/main/tv/SnowglassTV.apk', true, 302);
