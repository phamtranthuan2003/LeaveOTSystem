<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CsvFile
{
    public static function download(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'wb');

            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map([self::class, 'cell'], $headers), ',', '"', '');

            foreach ($rows as $row) {
                fputcsv($out, array_map([self::class, 'cell'], array_values($row)), ',', '"', '');
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Chặn công thức Excel khi mở tệp CSV.
     */
    public static function cell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        $text = (string) $value;

        return $text !== '' && preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'".$text : $text;
    }

    /**
     * @return array<int, array<int, string>>
     */
    public static function read(UploadedFile $file): array
    {
        $content = file_get_contents($file->getRealPath());

        if ($content === false) {
            return [];
        }

        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            return [];
        }

        fwrite($stream, self::toUtf8($content));
        rewind($stream);

        $rows = [];

        while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $rows[] = array_map(fn ($value) => is_string($value) ? trim($value) : $value, $row);
        }

        fclose($stream);

        return $rows;
    }

    public static function isEmptyRow(array $row): bool
    {
        foreach ($row as $cell) {
            if ($cell !== null && trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, int> field => column index
     */
    public static function columns(array $headers, array $aliases): array
    {
        $lookup = [];

        foreach ($headers as $index => $header) {
            $key = self::normalize(is_scalar($header) ? (string) $header : null);

            if ($key !== '' && ! array_key_exists($key, $lookup)) {
                $lookup[$key] = $index;
            }
        }

        $columns = [];

        foreach ($aliases as $field => $labels) {
            foreach ($labels as $label) {
                $key = self::normalize($label);

                if (array_key_exists($key, $lookup)) {
                    $columns[$field] = $lookup[$key];
                    break;
                }
            }
        }

        return $columns;
    }

    public static function normalize(?string $value): string
    {
        $value = mb_strtolower(trim((string) $value));

        if (class_exists(\Normalizer::class)) {
            $normalized = \Normalizer::normalize($value, \Normalizer::FORM_C);
            $value = $normalized === false ? $value : $normalized;
        }

        $value = preg_replace('/\p{Mn}+/u', '', $value) ?? $value;

        $map = [
            'a' => 'àáạảãâầấậẩẫăằắặẳẵäå',
            'e' => 'èéẹẻẽêềếệểễë',
            'i' => 'ìíịỉĩî',
            'o' => 'òóọỏõôồốộổỗơờớợởỡö',
            'u' => 'ùúụủũưừứựửữûü',
            'y' => 'ỳýỵỷỹ',
            'd' => 'đ',
            'c' => 'ç',
        ];

        $search = [];
        $replace = [];

        foreach ($map as $ascii => $letters) {
            foreach (mb_str_split($letters) as $letter) {
                $search[] = $letter;
                $replace[] = $ascii;
            }
        }

        $value = str_replace($search, $replace, $value);

        return trim(preg_replace('/[^a-z0-9.]+/', ' ', $value) ?? '');
    }

    public static function number(mixed $value): ?float
    {
        if ($value === null) {
            return null;
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $text = str_replace(["\u{00A0}", ' '], '', trim((string) $value));

        if ($text === '') {
            return null;
        }

        if (str_contains($text, ',') && str_contains($text, '.')) {
            $text = str_replace('.', '', $text);
            $text = str_replace(',', '.', $text);
        } else {
            $text = str_replace(',', '.', $text);
        }

        return is_numeric($text) ? (float) $text : null;
    }

    public static function bool(mixed $value, bool $default): bool
    {
        $text = self::normalize(is_scalar($value) ? (string) $value : null);

        if ($text === '') {
            return $default;
        }

        if (in_array($text, ['1', 'co', 'x', 'yes', 'y', 'true', 'bat', 'dang dung', 'active'], true)) {
            return true;
        }

        if (in_array($text, ['0', 'khong', 'no', 'n', 'false', 'tat', 'ngung', 'inactive'], true)) {
            return false;
        }

        return $default;
    }

    public static function date(mixed $value): ?Carbon
    {
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->startOfDay();
        }

        if ($value === null) {
            return null;
        }

        $text = trim((string) $value);

        if ($text === '') {
            return null;
        }

        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'd.m.Y', 'm/d/Y', 'd/m/y'] as $format) {
            if (! Carbon::hasFormat($text, $format)) {
                continue;
            }

            $date = Carbon::createFromFormat($format, $text);

            // Carbon chấp nhận tràn ngày (31/02 → 03/03); chỉ nhận ngày đúng nguyên bản.
            if ($date->format($format) !== $text) {
                continue;
            }

            return $date->startOfDay();
        }

        return null;
    }

    protected static function toUtf8(string $content): string
    {
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            return substr($content, 3);
        }

        if (str_starts_with($content, "\xFF\xFE")) {
            return (string) mb_convert_encoding(substr($content, 2), 'UTF-8', 'UTF-16LE');
        }

        if (str_starts_with($content, "\xFE\xFF")) {
            return (string) mb_convert_encoding(substr($content, 2), 'UTF-8', 'UTF-16BE');
        }

        if (mb_check_encoding($content, 'UTF-8')) {
            return $content;
        }

        foreach (['Windows-1258', 'Windows-1252'] as $encoding) {
            $converted = @mb_convert_encoding($content, 'UTF-8', $encoding);

            if (is_string($converted) && mb_check_encoding($converted, 'UTF-8')) {
                return $converted;
            }
        }

        return $content;
    }
}
