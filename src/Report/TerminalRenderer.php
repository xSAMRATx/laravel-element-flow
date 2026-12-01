<?php

namespace Xsamratx\ElementFlow\Report;

use Symfony\Component\Console\Formatter\OutputFormatter;

/**
 * Prints a TraceReport as a tree in the terminal.
 *
 * Paths are printed as "app/Http/Controllers/CvController.php:88", which
 * VS Code's terminal turns into a Ctrl+click link to that exact line.
 */
class TerminalRenderer
{
    public function __construct(private bool $withCode = false)
    {
    }

    /**
     * @return array<int, string> lines with Symfony console tags (<info>, <comment>...)
     */
    public function render(array $report): array
    {
        $out = [];
        $out[] = '<options=bold>Element Flow · '.$this->e($report['title']).'</>  <fg=gray>('.$report['id'].')</>';
        $out[] = '';
        $out[] = '<options=bold>In short</>';

        foreach ($report['summary'] as $sentence) {
            $out[] = '  • '.$this->e($sentence);
        }

        if ($report['warnings']) {
            $out[] = '';
            $out[] = '<fg=yellow;options=bold>Worth a look</>';

            foreach ($report['warnings'] as $warning) {
                $out[] = '  <fg=yellow>!</> '.$this->e($warning['text']).($warning['file'] ? '  <fg=cyan>'.$this->location($warning['file'], $warning['line']).'</>' : '');

                if ($warning['sql']) {
                    $out[] = '      <fg=gray>'.$this->e($warning['sql']).'</>';
                }
            }
        }

        foreach ($report['sections'] as $section) {
            $out[] = '';
            $out[] = '<options=bold>'.$section['number'].'. '.$this->e($section['title']).'</>'.($section['note'] ? '  <fg=gray>'.$this->e($section['note']).'</>' : '');
            $this->steps($section['steps'], $out, 1);
        }

        $out[] = '';
        $out[] = '<fg=gray>Legend: [exact] recorded live by Laravel · [scanned] found by searching your files (best guess)</>';

        return $out;
    }

    private function steps(array $steps, array &$out, int $depth): void
    {
        foreach ($steps as $step) {
            $indent = str_repeat('   ', $depth);
            $tag = match ($step['tag']) {
                'exact' => ' <fg=green>[exact]</>',
                'scanned' => ' <fg=magenta>[scanned]</>',
                default => '',
            };
            $where = $step['file'] ? '  <fg=cyan>'.$this->location($step['file'], $step['line']).'</>' : '';

            $out[] = $indent.'<fg=gray>'.$step['n'].'</> '.$this->e($step['text']).$tag.$where;

            if ($this->withCode && $step['code']) {
                foreach ($step['code'] as $number => $code) {
                    $out[] = $indent.'     <fg=gray>'.str_pad((string) $number, 5, ' ', STR_PAD_LEFT).' │</> '.$this->e($code);
                }
            }

            if (! empty($step['collapsed'])) {
                // Framework steps that are the same for every request: one short line is enough.
                $names = array_map(fn ($child) => strtok($child['text'], ' '), $step['children']);
                $out[] = $indent.'     <fg=gray>'.$this->e(implode(' → ', $names)).'</>';

                continue;
            }

            $this->steps($step['children'], $out, $depth + 1);
        }
    }

    private function location(string $file, ?int $line): string
    {
        return $this->e($file).($line ? ':'.$line : '');
    }

    private function e(?string $text): string
    {
        // Escape "<" so console formatting never eats parts of HTML or SQL.
        return OutputFormatter::escape((string) $text);
    }
}
