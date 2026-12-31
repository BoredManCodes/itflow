<?php

/*
 * Reading email in the charsets mbstring doesn't have - Windows-1250, 1253, 1256, 1257, 1258 and a few older ones.
 *
 * The mail library hands those to iconv with //TRANSLIT//IGNORE on the end. Alpine's iconv garbles the text when it
 * gets that, and without the iconv extension the library throws an error instead. Plain iconv() is fine on both, so
 * mailParserLoad() swaps in our own converter (functions/mail_charset_parser.php).
 */

/* Load ImapEngine and the mail parser. Use this rather than the autoloader anywhere an email gets read. */
function mailParserLoad() {
    static $loaded = false;
    if ($loaded) {
        return;
    }
    require_once dirname(__DIR__) . '/libs/vendor/autoload.php';
    require_once __DIR__ . '/mail_charset_parser.php';
    \ZBateson\MailMimeParser\MailMimeParser::addGlobalPhpDiContainerDefinition([
        \ZBateson\MbWrapper\MbWrapper::class => new \DI\Definition\Helper\AutowireDefinitionHelper(MailCharsetConverter::class),
        \ZBateson\MailMimeParser\Stream\StreamFactory::class => (new \DI\Definition\Helper\AutowireDefinitionHelper(MailCharsetStreamFactory::class))
            ->constructorParameter('throwExceptionReadingPartContentFromUnsupportedCharsets', new \DI\Definition\Reference('throwExceptionReadingPartContentFromUnsupportedCharsets')),
    ]);
    $loaded = true;
}

/*
 * $text in $charset as UTF-8, or null when it can't be read. $names is what iconv might know the charset as.
 */
function mailCharsetToUtf8($text, array $names) {
    foreach ($names as $name) {
        $utf8 = @iconv($name, 'UTF-8', $text);
        if ($utf8 !== false && ($utf8 !== '' || $text === '') && mb_check_encoding($utf8, 'UTF-8')) {
            return $utf8;
        }
    }
    // One bad byte fails the whole lot, so go byte by byte and only lose that one
    foreach ($names as $name) {
        $map = [];
        $known = 0;
        for ($byte = 128; $byte < 256; $byte++) {
            $char = @iconv($name, 'UTF-8', chr($byte));
            $good = $char !== false && $char !== '' && mb_check_encoding($char, 'UTF-8');
            $map[chr($byte)] = $good ? $char : "\u{FFFD}";
            $known += $good ? 1 : 0;
        }
        if ($known >= 64) { // fewer and it's a multibyte charset, or iconv doesn't know it
            return strtr($text, $map);
        }
    }
    return null;
}
