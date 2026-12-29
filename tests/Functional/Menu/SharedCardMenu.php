<?php

declare(strict_types=1);

namespace Nowo\TaskBoardBundle\Tests\Functional\Menu;

use DOMDocument;
use DOMElement;
use DOMXPath;
use PHPUnit\Framework\Assert;
use Symfony\Component\DomCrawler\Crawler;

use function array_filter;
use function array_intersect;
use function explode;
use function iterator_to_array;
use function libxml_clear_errors;
use function libxml_use_internal_errors;
use function rawurlencode;
use function str_contains;
use function str_replace;

/**
 * Since 3.34.0 (board.cards.menu: shared): what task-menu-shared.ts builds for a card, done in PHP, so the menu tests
 * read the same entries in both modes. A card with an inline menu is returned as is; a card with only its toggle gets the
 * page's `<template id="nowo-task-menu-items">` with its flags, id and title (the Status / Priority / Due slot keeps its
 * placeholder, filled by task-board.js from the other template).
 */
final class SharedCardMenu
{
    /** The card's menu: the card itself (inline), or the menu built from the page's template (shared). */
    public static function of(Crawler $page, string $taskId): Crawler
    {
        $card = $page->filter('[data-task-id="' . $taskId . '"]');
        $lazy = $card->filter('[data-nowo-task-menu-lazy]');
        if ($lazy->count() === 0) {
            return $card;
        }
        $template = $page->filter('template#nowo-task-menu-items');
        Assert::assertCount(1, $template, 'a card with only its toggle needs the page template');
        $flags = array_filter(explode(',', (string) $lazy->attr('data-nowo-task-menu-flags')), static fn (string $flag): bool => $flag !== '');

        $dom      = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div id="nowo-test-menu">' . $template->html() . '</div>');
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($dom);
        foreach (iterator_to_array($xpath->query('//*[@data-nowo-task-menu-flag]') ?: []) as $entry) {
            if ($entry instanceof DOMElement) {
                if (array_intersect(explode(' ', $entry->getAttribute('data-nowo-task-menu-flag')), $flags) === []) {
                    $entry->parentNode?->removeChild($entry);
                } else {
                    $entry->removeAttribute('data-nowo-task-menu-flag');
                }
            }
        }
        $title = (string) $card->attr('data-nowo-task-title');
        foreach (iterator_to_array($xpath->query('//*[@*]') ?: []) as $element) {
            if (!$element instanceof DOMElement) {
                continue;
            }
            foreach (iterator_to_array($element->attributes ?? []) as $attribute) {
                $value = $attribute->nodeValue ?? '';
                if (str_contains($value, '__TASK__') || str_contains($value, '__TITLE__')) {
                    $id = $attribute->nodeName === 'href' || $attribute->nodeName === 'data-nowo-ui-clipboard-text' ? rawurlencode($taskId) : $taskId;
                    $element->setAttribute($attribute->nodeName, str_replace(['__TASK__', '__TITLE__'], [$id, $title], $value));
                }
            }
        }
        foreach (iterator_to_array($xpath->query('//*[@data-nowo-task-menu-shared]') ?: []) as $slot) {
            if ($slot instanceof DOMElement) {
                $slot->setAttribute('data-column', (string) $lazy->attr('data-column'));
                $slot->setAttribute('data-priority', (string) $lazy->attr('data-priority'));
            }
        }
        $root = $dom->getElementById('nowo-test-menu');
        Assert::assertNotNull($root);

        return new Crawler((string) $dom->saveHTML($root));
    }
}
