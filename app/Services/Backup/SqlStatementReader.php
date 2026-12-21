<?php

namespace App\Services\Backup;

use Generator;
use RuntimeException;

/**
 * Streams SQL statements out of a (gzipped) dump one at a time, so a restore never holds the whole file.
 * Quote-aware: a statement ends at a `;` that closes a line outside '…', "…" and `…`; backslash escapes and
 * doubled quotes inside strings are respected. Lines starting with `--` between statements are comments.
 */
class SqlStatementReader
{
    /** @return Generator<int, string> */
    public static function fromGzip(string $path): Generator
    {
        $fp = @gzopen($path, 'rb');
        if ($fp === false) {
            throw new RuntimeException('Could not open '.basename($path).' as a gzip file.');
        }

        try {
            $buffer = '';
            $quote = null; // the open quote character, or null
            $escaped = false;

            while (($line = gzgets($fp)) !== false) {
                if ($quote === null && trim($buffer) === '' && str_starts_with(ltrim($line), '--')) {
                    continue;
                }

                $length = strlen($line);
                for ($i = 0; $i < $length; $i++) {
                    $char = $line[$i];

                    if ($quote !== null) {
                        if ($escaped) {
                            $escaped = false;
                        } elseif ($char === '\\' && $quote !== '`') {
                            $escaped = true;
                        } elseif ($char === $quote) {
                            $quote = null; // a doubled quote simply reopens on the next character
                        }

                        continue;
                    }

                    if ($char === "'" || $char === '"' || $char === '`') {
                        $quote = $char;
                    } elseif ($char === ';' && trim(substr($line, $i + 1)) === '') {
                        $statement = trim($buffer.substr($line, 0, $i));
                        $buffer = '';
                        if ($statement !== '') {
                            yield $statement;
                        }

                        continue 2;
                    }
                }

                $buffer .= $line;
            }

            if (! gzeof($fp)) {
                throw new RuntimeException('Could not read '.basename($path).' to the end.');
            }
            if ($quote !== null) {
                throw new RuntimeException(basename($path).' ends inside a quoted value; the file is incomplete.');
            }
            if (trim($buffer) !== '') {
                yield trim($buffer);
            }
        } finally {
            gzclose($fp);
        }
    }
}
