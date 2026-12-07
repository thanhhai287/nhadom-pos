<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class AuditVietnameseUiCommand extends Command
{
    protected $signature = 'ui:audit-vietnamese
        {--strict : Return non-zero exit code when remaining English UI strings are detected}
        {--json : Output audit findings as JSON}';

    protected $description = 'Quét toàn bộ Blade views tìm chuỗi giao diện tiếng Anh còn sót hoặc khóa dịch vi.json bị thiếu.';

    /**
     * Common English UI words in admin / POS interfaces that must be localized to Vietnamese.
     *
     * @var array<string>
     */
    private const ENGLISH_UI_VOCABULARY = [
        'account', 'action', 'actions', 'active', 'add', 'address', 'adjustment', 'adjustments',
        'alert', 'all', 'amount', 'apply', 'are', 'assign', 'back', 'balance', 'bank', 'branch',
        'cancel', 'cart', 'cash', 'categories', 'category', 'change', 'check', 'checkout', 'choose',
        'city', 'clear', 'click', 'close', 'code', 'company', 'completed', 'confirm', 'confirmation',
        'cost', 'country', 'create', 'created', 'currency', 'currencies', 'current', 'customer',
        'customers', 'dashboard', 'date', 'deactivated', 'default', 'delete', 'deleted', 'description',
        'detail', 'details', 'developed', 'discount', 'due', 'edit', 'enter', 'error', 'exchange',
        'expense', 'expenses', 'export', 'filter', 'first', 'footer', 'forgot', 'form', 'fresh',
        'from', 'full', 'general', 'generate', 'grand', 'group', 'here', 'home', 'image', 'images',
        'import', 'inactive', 'info', 'information', 'invoice', 'item', 'items', 'language', 'list',
        'loading', 'location', 'login', 'logout', 'mail', 'make', 'manage', 'management', 'max',
        'membership', 'method', 'min', 'month', 'more', 'name', 'net', 'new', 'next', 'no', 'none',
        'not', 'note', 'notes', 'notification', 'now', 'number', 'operator', 'optional', 'order',
        'ordered', 'other', 'overview', 'paid', 'partial', 'password', 'pay', 'payment', 'payments',
        'pending', 'per', 'percent', 'percentage', 'permission', 'permissions', 'phone', 'please',
        'position', 'prefix', 'previous', 'price', 'print', 'proceed', 'proceeding', 'product',
        'products', 'profile', 'profit', 'purchase', 'purchases', 'quantity', 'quotation',
        'quotations', 'rate', 'reason', 'receive', 'received', 'reference', 'refresh', 'register',
        'reload', 'remember', 'remove', 'report', 'reports', 'request', 'required', 'resend',
        'reset', 'return', 'returns', 'revenue', 'role', 'roles', 'sale', 'sales', 'save', 'saved',
        'search', 'select', 'send', 'sent', 'separator', 'server', 'session', 'setting', 'settings',
        'shipped', 'shipping', 'short', 'show', 'showing', 'sign', 'something', 'sorry', 'start',
        'status', 'stock', 'submit', 'subtotal', 'success', 'suffix', 'summary', 'supplier',
        'suppliers', 'sure', 'symbology', 'symbol', 'system', 'table', 'tax', 'thousand', 'time',
        'title', 'today', 'total', 'transfer', 'triangle', 'type', 'unit', 'units', 'unpaid',
        'update', 'updated', 'upload', 'user', 'users', 'value', 'verify', 'verification', 'version',
        'view', 'warehouse', 'warning', 'week', 'welcome', 'wrong', 'year', 'yes', 'your',
    ];

    /**
     * Technical / brand / international acronyms allowed in Vietnamese UI.
     *
     * @var array<string>
     */
    private const ALLOWED_TECHNICAL_WORDS = [
        'nha', 'dom', 'pos', 'email', 'excel', 'pdf', 'csv', 'xml', 'xsd', 'qr', 'vietqr',
        'k80', 'k57', 'a4', 'a5', 'a6', 'a7', 'barcode', 'ean', 'upc', 'sku', 'mst', 'vat',
        'gtgt', 'tncn', 'hkd', 'hddt', 'fifo', 'lifo', 'bqgq', 'smtp', 'host', 'port', 'tls',
        'ssl', 'api', 'url', 'id', 'uuid', 'bin', 'logo', 'favicon', 'avatar', 'voucher',
        'zalo', 'facebook', 'chrome', 'safari', 'edge', 'windows', 'mac', 'ctrl', 'alt',
        'shift', 'enter', 'esc', 'tab', 'px', 'mm', 'cm', 'kg', 'ml', 'mb', 'kb', 'vnd', 'usd',
        'super', 'admin', 'fpt', 'viettel', 'vnpt', 'misa', 'sinvoice', 'meinvoice', 'c128',
        'code128', 'ean13', 'ean8', 'upca', 'upce', 'http', 'https',
    ];

    public function handle(): int
    {
        $viJsonPath = resource_path('lang/vi.json');
        $viTranslations = is_file($viJsonPath)
            ? (json_decode((string) file_get_contents($viJsonPath), true) ?: [])
            : [];

        $englishLookup = array_fill_keys(self::ENGLISH_UI_VOCABULARY, true);
        $allowedLookup = array_fill_keys(self::ALLOWED_TECHNICAL_WORDS, true);

        $scanRoots = [
            resource_path('views'),
            base_path('Modules'),
        ];

        $bladeFiles = [];
        foreach ($scanRoots as $root) {
            if (!is_dir($root)) {
                continue;
            }
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
            foreach ($iterator as $file) {
                if (!$file->isFile() || !str_ends_with($file->getFilename(), '.blade.php')) {
                    continue;
                }
                $pathname = str_replace('\\', '/', $file->getPathname());
                if (str_contains($pathname, '/resources/views/vendor/')) {
                    continue;
                }
                $bladeFiles[] = $pathname;
            }
        }
        sort($bladeFiles);

        $findings = [];

        foreach ($bladeFiles as $filePath) {
            $rawContent = (string) file_get_contents($filePath);
            $relPath = ltrim(str_replace(str_replace('\\', '/', base_path()), '', $filePath), '/');

            // 1. Check __('...') and @lang('...') calls for missing Vietnamese translations when key is English
            if (preg_match_all('/(?:__|@lang)\(\s*(?:\'([^\'\\\\]*(?:\\\\.[^\'\\\\]*)*)\'|"([^"\\\\]*(?:\\\\.[^"\\\\]*)*)")/', $rawContent, $transMatches, PREG_OFFSET_CAPTURE)) {
                $countMatches = count($transMatches[0]);
                for ($mIdx = 0; $mIdx < $countMatches; $mIdx++) {
                    $singleVal = $transMatches[1][$mIdx][0] ?? '';
                    $doubleVal = $transMatches[2][$mIdx][0] ?? '';
                    $rawKey = $singleVal !== '' ? $singleVal : $doubleVal;
                    $transKey = stripcslashes($rawKey);
                    $offset = $transMatches[0][$mIdx][1];

                    if ($this->hasVietnameseDiacritics($transKey) || str_contains($transKey, '::') || preg_match('/^[a-z0-9_.-]+$/', $transKey)) {
                        continue;
                    }
                    if (!array_key_exists($transKey, $viTranslations)) {
                        if ($this->containsEnglishUiWord($transKey, $englishLookup, $allowedLookup)) {
                            $line = substr_count(substr($rawContent, 0, $offset), "\n") + 1;
                            $findings[] = [
                                'file' => $relPath,
                                'line' => $line,
                                'type' => 'missing_vi_json_key',
                                'text' => $transKey,
                            ];
                        }
                    }
                }
            }

            // 2. Check @section('title', '...') literal titles
            if (preg_match_all("/@section\\(\\s*['\"]title['\"]\\s*,\\s*['\"]([^'\"]+)['\"]\\s*\\)/", $rawContent, $titleMatches, PREG_OFFSET_CAPTURE)) {
                foreach ($titleMatches[1] as [$titleText, $offset]) {
                    if ($this->isUntranslatedEnglishText($titleText, $englishLookup, $allowedLookup)) {
                        $line = substr_count(substr($rawContent, 0, $offset), "\n") + 1;
                        $findings[] = [
                            'file' => $relPath,
                            'line' => $line,
                            'type' => 'section_title',
                            'text' => trim($titleText),
                        ];
                    }
                }
            }

            // 3. Strip non-visible blocks while preserving line numbers via newline replacement
            $sanitized = $this->preserveLinesReplace('/\{\{--[\s\S]*?--\}\}/', $rawContent);
            $sanitized = $this->preserveLinesReplace('/<!--[\s\S]*?-->/', $sanitized);
            $sanitized = $this->preserveLinesReplace('/<script\b[^>]*>[\s\S]*?<\/script>/i', $sanitized);
            $sanitized = $this->preserveLinesReplace('/<style\b[^>]*>[\s\S]*?<\/style>/i', $sanitized);
            $sanitized = $this->preserveLinesReplace('/@php\b[\s\S]*?@endphp/i', $sanitized);

            // Check visible attributes (placeholder, title, aria-label, alt) before stripping tags
            if (preg_match_all('/\b(?:placeholder|title|aria-label)\s*=\s*"([^"{}<>]+)"/i', $sanitized, $attrMatches, PREG_OFFSET_CAPTURE)) {
                foreach ($attrMatches[1] as [$attrVal, $offset]) {
                    if ($this->isUntranslatedEnglishText($attrVal, $englishLookup, $allowedLookup)) {
                        $line = substr_count(substr($sanitized, 0, $offset), "\n") + 1;
                        $findings[] = [
                            'file' => $relPath,
                            'line' => $line,
                            'type' => 'attribute',
                            'text' => trim($attrVal),
                        ];
                    }
                }
            }

            // Strip Blade expressions {{ ... }}, {!! ... !!}, Blade directives, and HTML tags (handling -> inside quoted attributes)
            $textOnly = $this->preserveLinesReplace('/\{!![\s\S]*?!!\}/', $sanitized);
            $textOnly = $this->preserveLinesReplace('/\{\{[\s\S]*?\}\}/', $textOnly);
            $textOnly = $this->preserveLinesReplace('/@[a-zA-Z_]+(?:\s*\((?:[^()]+|\((?:[^()]+|\([^()]*\))*\))*\))?/', $textOnly);
            $textOnly = $this->preserveLinesReplace('/<(?:[^>"\']|"[^"]*"|\'[^\']*\')+>/', $textOnly);

            $lines = explode("\n", $textOnly);
            foreach ($lines as $idx => $lineText) {
                $decoded = html_entity_decode($lineText, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $clean = trim(preg_replace('/\s+/', ' ', $decoded) ?? '');
                if ($clean === '') {
                    continue;
                }
                if ($this->isUntranslatedEnglishText($clean, $englishLookup, $allowedLookup)) {
                    $findings[] = [
                        'file' => $relPath,
                        'line' => $idx + 1,
                        'type' => 'text',
                        'text' => $clean,
                    ];
                }
            }
        }

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'scanned_files' => count($bladeFiles),
                'findings_count' => count($findings),
                'findings' => $findings,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        } else {
            $this->info(sprintf(
                'Đã quét %d file Blade. Phát hiện %d chuỗi giao diện tiếng Anh còn sót.',
                count($bladeFiles),
                count($findings)
            ));

            foreach (array_slice($findings, 0, 200) as $item) {
                $this->line(sprintf(
                    ' - [%s] %s:%d → %s',
                    $item['type'],
                    $item['file'],
                    $item['line'],
                    $item['text']
                ));
            }

            if (count($findings) > 200) {
                $this->warn(sprintf('... và %d dòng khác (dùng --json để xem đầy đủ).', count($findings) - 200));
            }
        }

        if ($this->option('strict') && count($findings) > 0) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function preserveLinesReplace(string $pattern, string $subject): string
    {
        return (string) preg_replace_callback($pattern, static function (array $m): string {
            $newlines = substr_count($m[0], "\n");
            return $newlines > 0 ? str_repeat("\n", $newlines) : ' ';
        }, $subject);
    }

    private function hasVietnameseDiacritics(string $text): bool
    {
        return (bool) preg_match('/[àáạảãâầấậẩẫăằắặẳẵèéẹẻẽêềếệểễìíịỉĩòóọỏõôồốộổỗơờớợởỡùúụủũưừứựửữỳýỵỷỹđÀÁẠẢÃÂẦẤẬẨẪĂẰẮẶẲẴÈÉẸẺẼÊỀẾỆỂỄÌÍỊỈĨÒÓỌỎÕÔỒỐỘỔỖƠỜỚỢỞỠÙÚỤỦŨƯỪỨỰỬỮỲÝỴỶỸĐ]/u', $text);
    }

    /**
     * @param  array<string, bool>  $englishLookup
     * @param  array<string, bool>  $allowedLookup
     */
    private function containsEnglishUiWord(string $text, array $englishLookup, array $allowedLookup): bool
    {
        if (!preg_match_all('/[A-Za-z]{2,}/', $text, $words)) {
            return false;
        }

        foreach ($words[0] as $word) {
            $lower = strtolower($word);
            if (isset($allowedLookup[$lower])) {
                continue;
            }
            if (isset($englishLookup[$lower])) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, bool>  $englishLookup
     * @param  array<string, bool>  $allowedLookup
     */
    private function isUntranslatedEnglishText(string $text, array $englishLookup, array $allowedLookup): bool
    {
        // If text already contains Vietnamese diacritics, check only if an obvious English phrase remains alongside
        if ($this->hasVietnameseDiacritics($text)) {
            return (bool) preg_match('/\b(?:POS System|Create|Update|Delete|Reset|Reload|Print|Account|Profile|Logout|Sign In|Forgot password|Developed by|Triangle Pos)\b/i', $text);
        }

        if ($this->containsEnglishUiWord($text, $englishLookup, $allowedLookup)) {
            return true;
        }

        // Also flag 3+ consecutive ASCII words that aren't all in the allowed technical list
        if (preg_match_all('/[A-Za-z]{3,}/', $text, $words)) {
            $unknownCount = 0;
            foreach ($words[0] as $w) {
                if (!isset($allowedLookup[strtolower($w)])) {
                    $unknownCount++;
                }
            }
            if ($unknownCount >= 3) {
                return true;
            }
        }

        return false;
    }
}
