<?php

declare(strict_types=1);

namespace RuangLulus\Core\Questions;

use DOMDocument;
use DOMElement;

/** Hanya bentuk dan teks yang dipertahankan. Skrip, tautan, gambar luar, gaya, dan metadata dibuang. */
final class SvgSanitizer
{
    private const array ELEMENTS = [
        'svg', 'g', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'path', 'text', 'tspan', 'title', 'desc',
    ];

    private const array ATTRIBUTES = [
        'viewBox', 'width', 'height', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'dx', 'dy', 'd', 'points',
        'transform', 'fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin',
        'stroke-dasharray', 'stroke-opacity', 'opacity', 'font-size', 'font-family', 'font-weight', 'text-anchor',
        'dominant-baseline', 'preserveAspectRatio', 'role', 'aria-label',
    ];

    private const string NAMESPACE = 'http://www.w3.org/2000/svg';

    /** @return string|null null bila file bukan SVG yang sah. */
    public static function clean(string $svg): ?string
    {
        // DOCTYPE bisa memuat entitas berbahaya dan tidak pernah dibutuhkan gambar soal.
        if (stripos($svg, '<!DOCTYPE') !== false || stripos($svg, '<!ENTITY') !== false) {
            return null;
        }

        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($svg, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $document->documentElement;

        if (! $loaded || $root?->localName !== 'svg' || $root->namespaceURI !== self::NAMESPACE) {
            return null;
        }

        // Disusun ulang dari nol, jadi hal yang tidak dikenal tidak mungkin ikut terbawa.
        $clean = new DOMDocument();
        $clean->appendChild(self::copy($root, $clean));

        return (string) $clean->saveXML($clean->documentElement);
    }

    private static function copy(DOMElement $source, DOMDocument $target): DOMElement
    {
        $element = $target->createElementNS(self::NAMESPACE, $source->localName);

        foreach ($source->attributes as $attribute) {
            if (
                $attribute->prefix === ''
                && in_array($attribute->name, self::ATTRIBUTES, true)
                && preg_match('/url\s*\(|script:|data:/i', $attribute->value) !== 1
            ) {
                $element->setAttribute($attribute->name, $attribute->value);
            }
        }

        foreach ($source->childNodes as $child) {
            if ($child instanceof DOMElement) {
                if ($child->namespaceURI === self::NAMESPACE && in_array($child->localName, self::ELEMENTS, true)) {
                    $element->appendChild(self::copy($child, $target));
                }
            } elseif ($child->nodeType === XML_TEXT_NODE) {
                $element->appendChild($target->createTextNode($child->nodeValue ?? ''));
            }
        }

        return $element;
    }
}
