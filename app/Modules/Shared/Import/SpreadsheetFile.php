<?php

namespace App\Modules\Shared\Import;

use DateTimeInterface;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use RuntimeException;

/** Leitura (streaming) e escrita de .xlsx/.csv com openspout (ADR 009). */
final class SpreadsheetFile
{
    /**
     * Lê a primeira folha: devolve as linhas como [chave de coluna => valor], indexadas pelo nº da linha no ficheiro.
     * Linhas totalmente vazias são ignoradas.
     *
     * @param  array<string, array{header: string, example: string, required: bool}>  $columns
     * @return \Generator<int, array<string, string>>
     *
     * @throws RuntimeException se o cabeçalho não corresponder ao modelo
     */
    public static function rows(string $path, string $extension, array $columns): \Generator
    {
        $reader = strtolower($extension) === 'csv'
            ? new CsvReader(new CsvOptions(FIELD_DELIMITER: self::detectDelimiter($path)))
            : new XlsxReader;

        $reader->open($path);

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $map = null;
                $line = 0;

                foreach ($sheet->getRowIterator() as $row) {
                    $line++;
                    $values = array_map(self::cell(...), $row->toArray());

                    if ($map === null) {
                        $map = self::mapHeader($values, $columns);

                        continue;
                    }

                    if (implode('', $values) === '') {
                        continue;
                    }

                    $data = [];
                    foreach ($map as $index => $key) {
                        $data[$key] = $values[$index] ?? '';
                    }

                    yield $line => $data;
                }

                if ($map === null) {
                    throw new RuntimeException('O ficheiro está vazio.');
                }

                break; // só a primeira folha
            }
        } finally {
            $reader->close();
        }
    }

    /**
     * @param  array<string, array{header: string, example: string, required: bool}>  $columns
     */
    public static function writeTemplate(string $path, array $columns): void
    {
        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValuesWithStyle(array_column($columns, 'header'), (new Style)->withFontBold(true)));
        $writer->addRow(Row::fromValues(array_column($columns, 'example'), detectFormulas: false));
        $writer->close();
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<string, array{header: string, example: string, required: bool}>  $columns
     * @return array<int, string> índice da coluna no ficheiro => chave
     */
    private static function mapHeader(array $headers, array $columns): array
    {
        $lookup = [];
        foreach ($columns as $key => $column) {
            $lookup[self::slug($column['header'])] = $key;
            $lookup[self::slug($key)] = $key;
        }

        $map = [];
        foreach ($headers as $index => $header) {
            $key = $lookup[self::slug($header)] ?? null;
            if ($key !== null) {
                $map[$index] = $key;
            }
        }

        $missing = array_diff(
            array_keys(array_filter($columns, fn (array $c) => $c['required'])),
            array_values($map),
        );

        if ($missing !== []) {
            $names = array_map(fn (string $k) => $columns[$k]['header'], $missing);
            throw new RuntimeException('Faltam colunas obrigatórias no cabeçalho: '.implode(', ', $names).'. Use o modelo disponibilizado.');
        }

        return $map;
    }

    private static function cell(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_float($value) && floor($value) === $value => (string) (int) $value,
            is_bool($value) => $value ? '1' : '0',
            is_scalar($value) => trim((string) $value),
            default => '',
        };
    }

    private static function slug(string $value): string
    {
        return Str::slug(Str::ascii($value), '_');
    }

    private static function detectDelimiter(string $path): string
    {
        $handle = fopen($path, 'r');
        $first = $handle !== false ? (string) fgets($handle) : '';
        if ($handle !== false) {
            fclose($handle);
        }

        return substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
    }
}
