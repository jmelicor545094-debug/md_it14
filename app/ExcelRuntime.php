<?php

namespace App;

use PhpOffice\PhpSpreadsheet\Spreadsheet;

class ExcelRuntime
{
    public function problem(): ?string
    {
        $missing = [];
        if (! class_exists(Spreadsheet::class)) {
            $missing[] = 'PhpSpreadsheet is not installed';
        }
        foreach (['zip', 'gd', 'mbstring', 'fileinfo', 'xml', 'xmlwriter', 'simplexml', 'dom',
            'ctype', 'filter', 'iconv', 'libxml', 'xmlreader', 'zlib', 'bcmath'] as $extension) {
            if (! extension_loaded($extension)) {
                $missing[] = "the PHP $extension extension is not enabled";
            }
        }

        return $missing ? implode(' and ', $missing).'.' : null;
    }
}
