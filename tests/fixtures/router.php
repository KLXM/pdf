<?php

/* Router of the built-in web server in PdfTest::testRemoteResourcesAreNotFetched(): logs every request. */
file_put_contents((string) getenv('PDF_TEST_LOG'), $_SERVER['REQUEST_URI'] . "\n", FILE_APPEND);
header('Content-Type: image/png');
echo base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
