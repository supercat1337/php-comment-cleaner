<?php
// tests/CommentCleanerTest.php
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../comment_cleaner.php';

class CommentCleanerTest extends TestCase
{
    public function testRemoveCommentsBasic()
    {
        $cleaner = new CommentCleaner();
        $reflection = new ReflectionClass($cleaner);
        $method = $reflection->getMethod('removeComments');
        $method->setAccessible(true);

        $php = "<?php\n// This is a comment\n/* Block comment */\necho 'Hello'; // Inline\n";
        $expected = "<?php\necho 'Hello'; ";
        $result = $method->invoke($cleaner, $php);
        $this->assertStringContainsString("echo 'Hello';", $result);
        $this->assertStringNotContainsString('//', $result);
        $this->assertStringNotContainsString('/*', $result);
    }

    public function testPreserveLicenseComment()
    {
        $cleaner = new CommentCleaner();
        $reflection = new ReflectionClass($cleaner);
        $method = $reflection->getMethod('removeComments');
        $method->setAccessible(true);

        $php = "<?php\n/**\n * Copyright 2024\n * MIT License\n */\necho 1;\n";
        $result = $method->invoke($cleaner, $php);
        $this->assertStringContainsString('Copyright', $result);
        $this->assertStringContainsString('MIT License', $result);
    }

    public function testRemoveLicenseCommentOption()
    {
        $cleaner = new CommentCleaner();
        $cleaner->setOptions(['preserve_licenses' => false]);
        $reflection = new ReflectionClass($cleaner);
        $method = $reflection->getMethod('removeComments');
        $method->setAccessible(true);

        $php = "<?php\n/**\n * Copyright 2024\n * MIT License\n */\necho 1;\n";
        $result = $method->invoke($cleaner, $php);
        $this->assertStringNotContainsString('Copyright', $result);
        $this->assertStringNotContainsString('MIT License', $result);
    }

    public function testNormalizeEmptyLines()
    {
        $cleaner = new CommentCleaner();
        $reflection = new ReflectionClass($cleaner);
        $method = $reflection->getMethod('normalizeEmptyLines');
        $method->setAccessible(true);

        $php = "<?php\n\n\n\necho 1;\n\n\n\n";
        $result = $method->invoke($cleaner, $php);
        // There should be no more than one consecutive empty line
        $this->assertDoesNotMatchRegularExpression('/\n{3,}/', $result);
    }
}
