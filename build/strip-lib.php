<?php
// Composer post-install/post-update script: removes library folders that must not ship in the plugin.
// Runs inside composer, so it has the same file ownership as the files it deletes.

$paths = [
    __DIR__ . '/../ownerrez/lib/ownerrez/orez-api/test',
];

function strip_lib_remove($path)
{
    if (is_link($path) || is_file($path))
        return unlink($path);

    if (!is_dir($path))
        return true;

    foreach (scandir($path) as $entry) {
        if ($entry !== '.' && $entry !== '..' && !strip_lib_remove($path . DIRECTORY_SEPARATOR . $entry))
            return false;
    }

    return rmdir($path);
}

foreach ($paths as $path) {
    if (!strip_lib_remove($path)) {
        fwrite(STDERR, "Could not remove $path\n");
        exit(1);
    }
}
