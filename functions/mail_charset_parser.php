<?php

/*
 * The two parts of the mail library mailParserLoad() (functions/mail_charset.php) swaps out. Kept out of libs/ so a
 * library update doesn't wipe them. Load it through mailParserLoad(), the autoloader has to be there first.
 */

use Psr\Http\Message\StreamInterface;
use ZBateson\MailMimeParser\Stream\StreamFactory;
use ZBateson\MbWrapper\MbWrapper;

/* Used for headers, and to check a charset can be read at all */
class MailCharsetConverter extends MbWrapper {

    private static $mb_names = null;

    private static function plainName($charset) {
        return preg_replace('/[^A-Z0-9]+/', '', strtoupper($charset));
    }

    /* Whether mbstring has it, which the library already handles fine */
    public function mbReads($charset) {
        if (self::$mb_names === null) {
            self::$mb_names = array_flip(array_map([self::class, 'plainName'], mb_list_encodings())) + self::MB_ALIASES;
        }
        return isset(self::$mb_names[self::plainName(explode('//', $charset)[0])]);
    }

    /* UTF-8, or null when it can't be read */
    public function toUtf8($text, $charset) {
        $charset = explode('//', $charset)[0];
        return mailCharsetToUtf8($text, array_unique([self::ICONV_ALIASES[self::plainName($charset)] ?? $charset, $charset]));
    }

    public function convert(string $str, string $fromCharset, string $toCharset): string {
        if ($str !== '' && !$this->mbReads($fromCharset)) {
            $utf8 = $this->toUtf8($str, $fromCharset);
            if ($utf8 !== null) {
                return parent::convert($utf8, 'UTF-8', $toCharset);
            }
        }
        return parent::convert($str, $fromCharset, $toCharset);
    }
}

/* Used for the body. The library's own stream makes its own converter, so it's handed UTF-8 instead. */
class MailCharsetStreamFactory extends StreamFactory {

    public function newCharsetStream(StreamInterface $stream, string $streamCharset, string $stringCharset): StreamInterface {
        $converter = new MailCharsetConverter();
        if (!$converter->mbReads($streamCharset)) {
            $text = $stream->getContents();
            $utf8 = $text !== '' ? $converter->toUtf8($text, $streamCharset) : null;
            if ($utf8 !== null) {
                return parent::newCharsetStream(\GuzzleHttp\Psr7\Utils::streamFor($utf8), 'UTF-8', $stringCharset);
            }
            if ($text !== '' && $stream->isSeekable()) {
                $stream->rewind();
            }
        }
        return parent::newCharsetStream($stream, $streamCharset, $stringCharset);
    }
}
