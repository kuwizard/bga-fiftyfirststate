<?php
declare(strict_types=1);

namespace BgaTools\Harness;

/** BGA's `.jsonc` files: JSON with `//` and `/* *\/` comments and trailing commas. */
final class Jsonc
{
    /** A metadata file of the game: `.jsonc` if there is one, else `.json`. */
    public static function gameFile(string $gameDir, string $name): array
    {
        $jsonc = "{$gameDir}/{$name}.jsonc";

        return self::decodeFile(is_file($jsonc) ? $jsonc : "{$gameDir}/{$name}.json");
    }

    public static function decodeFile(string $path): array
    {
        return self::decode(file_get_contents($path) ?: throw new \RuntimeException("Cannot read {$path}"));
    }

    public static function decode(string $text): array
    {
        $out = '';
        $len = strlen($text);
        for ($i = 0; $i < $len; $i++) {
            $c = $text[$i];
            if ($c === '"') {
                $j = $i + 1;
                while ($j < $len && $text[$j] !== '"') {
                    $j += $text[$j] === '\\' ? 2 : 1;
                }
                $out .= substr($text, $i, $j - $i + 1);
                $i = $j;
            } elseif ($c === '/' && ($text[$i + 1] ?? '') === '/') {
                while ($i < $len && $text[$i] !== "\n") {
                    $i++;
                }
                $out .= "\n";
            } elseif ($c === '/' && ($text[$i + 1] ?? '') === '*') {
                $end = strpos($text, '*/', $i + 2);
                $i = $end === false ? $len : $end + 1;
            } else {
                $out .= $c;
            }
        }
        $out = preg_replace('/,(\s*[}\]])/', '$1', $out);

        return json_decode($out, true, flags: JSON_THROW_ON_ERROR);
    }
}
