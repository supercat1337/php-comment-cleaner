#!/usr/bin/env php
<?php

/**
 * Utility for removing comments from PHP code
 * 
 * @version 2.0
 * @license MIT
 */

class CommentCleaner
{
    private array $commentTokens;
    private bool $preserveLicenses = true;
    private bool $removeEmptyLines = true;
    private bool $backupOriginal = true;
    private bool $verbose = false;
    private array $stats = [
        'files_processed' => 0,
        'comments_removed' => 0,
        'bytes_saved' => 0,
        'errors' => []
    ];

    public function __construct()
    {
        $this->commentTokens = [T_COMMENT];
        
        if (defined('T_DOC_COMMENT')) {
            $this->commentTokens[] = T_DOC_COMMENT;
        }
        
        /*
        // Some PHP versions do not define T_ML_COMMENT; check before using
        if (defined('T_ML_COMMENT')) {
            $this->commentTokens[] = T_ML_COMMENT;
        }
        */
    }

    /**
     * Sets cleaning options
     */
    public function setOptions(array $options): void
    {
        if (isset($options['preserve_licenses'])) {
            $this->preserveLicenses = (bool)$options['preserve_licenses'];
        }
        
        if (isset($options['remove_empty_lines'])) {
            $this->removeEmptyLines = (bool)$options['remove_empty_lines'];
        }
        
        if (isset($options['backup'])) {
            $this->backupOriginal = (bool)$options['backup'];
        }
        
        if (isset($options['verbose'])) {
            $this->verbose = (bool)$options['verbose'];
        }
    }

    /**
     * Cleans comments from a file
     */
    public function cleanFile(string $inputFile, ?string $outputFile = null): bool
    {
        if (!file_exists($inputFile)) {
            $this->logError("File not found: {$inputFile}");
            return false;
        }

        if (!is_readable($inputFile)) {
            $this->logError("No read permission for file: {$inputFile}");
            return false;
        }

        $originalContent = file_get_contents($inputFile);
        if ($originalContent === false) {
            $this->logError("Failed to read file: {$inputFile}");
            return false;
        }

        $originalSize = strlen($originalContent);
        
        try {
            $cleanedContent = $this->removeComments($originalContent);
        } catch (Throwable $e) {
            $this->logError("Error processing file {$inputFile}: " . $e->getMessage());
            return false;
        }

        if ($this->removeEmptyLines) {
            $cleanedContent = $this->normalizeEmptyLines($cleanedContent);
        }

        $outputPath = $outputFile ?? $inputFile;
        
        // Create backup if required
        if ($this->backupOriginal && $outputPath === $inputFile) {
            $backupFile = $inputFile . '.bak';
            if (!copy($inputFile, $backupFile)) {
                $this->logError("Failed to create backup for file: {$inputFile}");
            } elseif ($this->verbose) {
                echo "Backup created: {$backupFile}" . PHP_EOL;
            }
        }

        // Check write permissions
        if (file_exists($outputPath) && !is_writable($outputPath)) {
            $this->logError("No write permission for file: {$outputPath}");
            return false;
        }

        // Check output directory
        $outputDir = dirname($outputPath);
        if (!is_dir($outputDir) || !is_writable($outputDir)) {
            $this->logError("No write permission for directory: {$outputDir}");
            return false;
        }

        if (file_put_contents($outputPath, $cleanedContent) === false) {
            $this->logError("Failed to write file: {$outputPath}");
            return false;
        }

        // Update statistics
        $this->stats['files_processed']++;
        $this->stats['comments_removed'] += substr_count($originalContent, '/*') + substr_count($originalContent, '//');
        $this->stats['bytes_saved'] += $originalSize - strlen($cleanedContent);

        if ($this->verbose) {
            echo "Processed file: {$inputFile}" . PHP_EOL;
            echo "  Original size: " . $this->formatBytes($originalSize) . PHP_EOL;
            echo "  Cleaned size: " . $this->formatBytes(strlen($cleanedContent)) . PHP_EOL;
            echo "  Space saved: " . $this->formatBytes($originalSize - strlen($cleanedContent)) . PHP_EOL;
        }

        return true;
    }

    /**
     * Cleans directory recursively
     */
    public function cleanDirectory(string $directory, ?string $outputDir = null): bool
    {
        if (!is_dir($directory)) {
            $this->logError("Directory not found: {$directory}");
            return false;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        $success = true;
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $relativePath = substr($file->getPathname(), strlen($directory) + 1);
                
                if ($outputDir) {
                    $outputFile = $outputDir . DIRECTORY_SEPARATOR . $relativePath;
                    $outputFileDir = dirname($outputFile);
                    
                    if (!is_dir($outputFileDir)) {
                        mkdir($outputFileDir, 0755, true);
                    }
                } else {
                    $outputFile = null;
                }
                
                if (!$this->cleanFile($file->getPathname(), $outputFile)) {
                    $success = false;
                }
            }
        }

        return $success;
    }

    /**
     * Removes comments from content
     */
    private function removeComments(string $content): string
    {
        $tokens = token_get_all($content);
        $result = '';
        $inLicenseBlock = false;

        foreach ($tokens as $token) {
            if (is_array($token)) {
                [$tokenType, $tokenValue] = $token;
                
                // Check if this is a license comment
                if ($this->preserveLicenses && $this->isLicenseComment($tokenValue)) {
                    $result .= $tokenValue;
                    $inLicenseBlock = true;
                    continue;
                }
                
                // Skip comments
                if (in_array($tokenType, $this->commentTokens, true)) {
                    continue;
                }
                
                $token = $tokenValue;
            }

            $result .= $token;
            
            // Reset license flag after non-comment token
            if ($inLicenseBlock && !is_array($token)) {
                $inLicenseBlock = false;
            }
        }

        return $result;
    }

    /**
     * Checks if comment is a license comment
     */
    private function isLicenseComment(string $comment): bool
    {
        $licenseKeywords = [
            'license', 'copyright', 'mit', 'gpl', 'apache', 'bsd',
            'лицензия', 'авторское право', 'копирайт'
        ];

        $commentLower = strtolower($comment);
        
        foreach ($licenseKeywords as $keyword) {
            if (strpos($commentLower, $keyword) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Normalizes empty lines
     */
    private function normalizeEmptyLines(string $content): string
    {
        // Remove multiple empty lines, keep at most one
        $content = preg_replace("/\n{3,}/", "\n\n", $content);
        
        // Remove empty lines at the beginning and end of file
        $content = preg_replace('/^\s+|\s+$/m', '', $content);
        
        return $content;
    }

    /**
     * Formats bytes to human-readable format
     */
    public function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $index = 0;
        
        while ($bytes >= 1024 && $index < count($units) - 1) {
            $bytes /= 1024;
            $index++;
        }
        
        return round($bytes, 2) . ' ' . $units[$index];
    }

    /**
     * Logs error
     */
    private function logError(string $message): void
    {
        $this->stats['errors'][] = $message;
        
        if ($this->verbose) {
            fwrite(STDERR, "Error: {$message}" . PHP_EOL);
        }
    }

    /**
     * Returns statistics
     */
    public function getStats(): array
    {
        return $this->stats;
    }

    /**
     * Prints help information
     */
    public static function printHelp(): void
    {
        echo <<<HELP
PHP Comment Cleaner Utility

Usage:
  php comment_cleaner.php [options] <input_file_or_directory> [output_file_or_directory]

Options:
  -r, --recursive           Process directories recursively
  -b, --no-backup           Do not create backup files
  -l, --remove-licenses     Remove license comments
  -e, --keep-empty-lines    Preserve empty lines
  -v, --verbose             Verbose output
  -h, --help                Show this help message

Examples:
  php comment_cleaner.php script.php
  php comment_cleaner.php script.php cleaned.php
  php comment_cleaner.php -r src/ cleaned/
  php comment_cleaner.php -v -b script.php

HELP;
    }
}

/**
 * Main function
 */
function main(array $argv): int
{
    // Check if help was requested
    if (in_array('-h', $argv) || in_array('--help', $argv)) {
        CommentCleaner::printHelp();
        return 0;
    }

    // Parse arguments
    $options = [
        'recursive' => false,
        'backup' => true,
        'preserve_licenses' => true,
        'remove_empty_lines' => true,
        'verbose' => false,
    ];

    $positionalArgs = [];
    
    for ($i = 1; $i < count($argv); $i++) {
        switch ($argv[$i]) {
            case '-r':
            case '--recursive':
                $options['recursive'] = true;
                break;
            case '-b':
            case '--no-backup':
                $options['backup'] = false;
                break;
            case '-l':
            case '--remove-licenses':
                $options['preserve_licenses'] = false;
                break;
            case '-e':
            case '--keep-empty-lines':
                $options['remove_empty_lines'] = false;
                break;
            case '-v':
            case '--verbose':
                $options['verbose'] = true;
                break;
            default:
                if ($argv[$i][0] !== '-') {
                    $positionalArgs[] = $argv[$i];
                }
                break;
        }
    }

    // Check for required arguments
    if (count($positionalArgs) < 1) {
        fwrite(STDERR, "Error: Input file or directory not specified" . PHP_EOL);
        CommentCleaner::printHelp();
        return 1;
    }

    $input = $positionalArgs[0];
    $output = $positionalArgs[1] ?? null;

    $cleaner = new CommentCleaner();
    $cleaner->setOptions($options);

    $success = false;
    
    if ($options['recursive'] && is_dir($input)) {
        $success = $cleaner->cleanDirectory($input, $output);
    } elseif (is_file($input)) {
        $success = $cleaner->cleanFile($input, $output);
    } else {
        fwrite(STDERR, "Error: Input path is not a file or directory" . PHP_EOL);
        return 1;
    }

    // Display statistics
    $stats = $cleaner->getStats();
    
    if ($options['verbose']) {
        echo PHP_EOL . "Statistics:" . PHP_EOL;
        echo "  Files processed: {$stats['files_processed']}" . PHP_EOL;
        echo "  Comments removed: {$stats['comments_removed']}" . PHP_EOL;
        echo "  Space saved: " . $cleaner->formatBytes($stats['bytes_saved']) . PHP_EOL;
        
        if (!empty($stats['errors'])) {
            echo PHP_EOL . "Errors:" . PHP_EOL;
            foreach ($stats['errors'] as $error) {
                echo "  - {$error}" . PHP_EOL;
            }
        }
    }

    return $success ? 0 : 1;
}

// Run the application only if executed directly, not when included (e.g., by PHPUnit)
if (PHP_SAPI === 'cli' && isset($argv)) {
    exit(main($argv));
}