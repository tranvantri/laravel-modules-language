<?php

namespace Nwidart\Modules\Language\Support;

final readonly class ExportResult
{
    /**
     * @param list<string> $files Files written.
     * @param int $lines Database lines written into those files.
     * @param list<string> $skipped Namespaces or groups that could not be exported, with the reason.
     */
    public function __construct(
        public array $files = [],
        public int $lines = 0,
        public array $skipped = [],
    ) {
    }
}
