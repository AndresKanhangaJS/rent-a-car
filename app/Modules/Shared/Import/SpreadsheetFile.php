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
use ZipArchive;

/** Leitura (streaming) e escrita de .xlsx/.csv com openspout (ADR 009). */
final class SpreadsheetFile
{
    /** Protecção contra «zip bombs»: tamanho descomprimido máximo de um .xlsx. */
    public const int MAX_UNCOMPRESSED_BYTES = 50 * 1024 * 1024;

    public const int MAX_ZIP_ENTRIES = 500;

    /** Texto máximo por célula (nenhum campo importável é maior). */
    public const int MAX_CELL_LENGTH = 2000;

    /**
     * Lê a primeira folha: devolve as linhas como [chave de coluna => valor], indexadas pelo nº da linha no ficheiro.
     * Linhas totalmente vazias são ignoradas, mas contam para o limite físico `$maxLines`.
     *
     * @param  array<string, array{header: string, example: string, required: bool}>  $columns
     * @return \Generator<int, array<string, string>>
     *
     * @throws RuntimeException se o cabeçalho não corresponder ao modelo
     */
    public static function rows(string $path, string $extension, array $columns, int $maxLines = 10_001): \Generator
    {
        if (strtolower($extension) !== 'csv') {
            self::assertSafeXlsx($path);
        }

        $reader = strtolower($extension) === 'csv'
            ? new CsvReader(new CsvOptions(FIELD_DELIMITER: self::detectDelimiter($path)))
            : new XlsxReader;

        $reader->open($path);

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $map = null;
                $line = 0;

                foreach ($sheet->getRowIterator() as $row) {
                    if (++$line > $maxLines) {
                        throw new RuntimeException('O ficheiro tem demasiadas linhas (incluindo linhas vazias). Remova as linhas vazias ou divida-o.');
                    }

                    $values = array_map(self::cell(...), $row->toArray());

                    foreach ($values as $value) {
                        if (mb_strlen($value) > self::MAX_CELL_LENGTH) {
                            throw new RuntimeException("Linha {$line}: uma célula excede ".self::MAX_CELL_LENGTH.' caracteres.');
                        }
                    }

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

    private static function assertSafeXlsx(string $path): void
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('O ficheiro .xlsx é inválido ou está danificado.');
        }

        try {
            if ($zip->numFiles > self::MAX_ZIP_ENTRIES) {
                throw new RuntimeException('O ficheiro .xlsx tem uma estrutura inválida.');
            }

            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $total += (int) ($zip->statIndex($i)['size'] ?? 0);

                if ($total > self::MAX_UNCOMPRESSED_BYTES) {
                    throw new RuntimeException('O conteúdo do ficheiro é demasiado grande. Divida-o em vários ficheiros.');
                }
            }
        } finally {
            $zip->close();
        }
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
