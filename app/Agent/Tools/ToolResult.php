<?php

namespace App\Agent\Tools;

final class ToolResult
{
    public function __construct(public readonly string $content, public readonly bool $error = false) {}

    public static function text(string $text): self
    {
        return new self($text);
    }

    public static function json(mixed $data): self
    {
        return new self((string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public static function error(string $message): self
    {
        return new self($message, true);
    }

    public function limited(int $max): self
    {
        return mb_strlen($this->content) > $max
            ? new self(mb_substr($this->content, 0, $max)."\n[cut to {$max} characters]", $this->error)
            : $this;
    }
}
