<?php

declare(strict_types=1);

require_once(dirname(__DIR__) . "/vendor/autoload.php");

use TelegramBot\Api\Client;
use TelegramBot\Api\BotApi;
use TelegramBot\Api\Exception;
use TgMarkdownParser\Parser;
use CURLFile;

const DEBUG_USER = "pwsdotru";

try {
    $config = parse_ini_file(__DIR__ . "/config.ini");
    $bot = new Client($config["TOKEN"]);
    $api = new BotApi($config["TOKEN"]);

    $bot->command('help', function ($message) use ($bot) {
        $msg = "Bot help you save text and format for any telegram post. Just forward any post to bot and get text file with markdown.";
        $bot->sendMessage($message->getChat()->getId(), $msg, "markdown");
    });

    $bot->command('start', function ($message) use ($bot) {
        /** @var \TelegramBot\Api\Types\Message $message */
        $username = $message->getFrom()->getUsername();
        $msg = sprintf("Hi, %s. I'm can help you save any telegram post. Type /help for details", $username);
        $bot->sendMessage($message->getChat()->getId(), $msg, "markdown");
    });

    $bot->on(function ($update) use ($bot, $api) {
        /** @var \TelegramBot\Api\Types\Update $update */
        /** @var \TelegramBot\Api\Types\Message $message */
        $message = $update->getMessage();
        try {
            /** @var \TelegramBot\Api\Types\Document $doc */
            $doc = $message->getDocument();
            if (null !== $doc && in_array($doc->getMimeType(), ["text/markdown", "application/octet-stream"])) {
                $content = $api->downloadFile($doc->getFileId());
                $type = "text/markdown" === $doc->getMimeType() ? "markdown" : "html";
                if ($content) {
                    $bot->sendMessage($message->getChat()->getId(), $content, $type);
                }
                return;
            }
            if (DEBUG_USER === $message->getFrom()->getUsername()) {
                $origfile = tempnam(sys_get_temp_dir(), 'origifile');
                if ($origfile) {
                    file_put_contents($origfile, $message->getText());
                    $original = new CURLFile($origfile, "plain/text", "original" . $message->getMessageId() . ".txt");
                    $bot->sendDocument(
                        $message->getChat()->getId(),
                        $original,
                        null,
                        $message->getMessageId()
                    );
                    unlink($origfile);
                }
                $entities = $message->getEntities();
                if (!empty($entities)) {
                    $entityfile = tempnam(sys_get_temp_dir(), 'entity');
                    if ($entityfile) {
                        file_put_contents($entityfile, print_r($entities, true));
                        $entity = new CURLFile($entityfile, "plain/text", "entity" . $message->getMessageId() . ".txt");
                        $bot->sendDocument(
                            $message->getChat()->getId(),
                            $entity,
                            null,
                            $message->getMessageId()
                        );
                        unlink($entityfile);
                    }
                }
            }
            $tempfile = tempnam(sys_get_temp_dir(), 'getformatbot');
            if ($tempfile) {
                $entities = [];
                /** @var TelegramBot\Api\Types\MessageEntity $e */
                foreach ($message->getEntities() as $e) {
                    $entities[] = [
                        'type' => $e->getType(),
                        'offset' => $e->getOffset(),
                        'length' => $e->getLength(),
                        'url' => $e->getUrl(),
                        ];
                }
                $parser = new Parser($message->getText(), $entities);
                $parser->parse();
                file_put_contents($tempfile, $parser->getMarkdown());
                $file = new CURLFile($tempfile, "plain/text", "post" . $message->getMessageId() . ".md");
                $bot->sendDocument(
                    $message->getChat()->getId(),
                    $file,
                    null,
                    $message->getMessageId()
                );
                unlink($tempfile);
            }
        } catch (Throwable $e) {
            if (DEBUG_USER === $message->getFrom()->getUsername()) {
                $bot->sendMessage($message->getChat()->getId(), $e->getMessage());
            }
            error_log(sprintf("Exception: %s on %s:%d\n\n", $e->getMessage(), $e->getFile(), $e->getLine()));
        }
    }, function ($message) use ($bot) {
        return true;
    });
    $bot->run();
} catch (Exception $e) {
    error_log(sprintf("Exception: %s on %s:%d\n\n", $e->getMessage(), $e->getFile(), $e->getLine()));
    exit(1);
}
