<?php

namespace App\Support\Documentation;

use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;

/**
 * Documentation screenshots are plain files under public/images. The knowledge base plugin resolves every other
 * image through the Vite manifest, where a missing entry throws and would take down each screen offering the page.
 */
class PublicImageRenderer implements NodeRendererInterface
{
    /**
     * Returns null for any other image, leaving it to the plugin's renderer.
     */
    public function render(Node $node, ChildNodeRendererInterface $childRenderer): ?HtmlElement
    {
        Image::assertInstanceOf($node);

        if (! str_starts_with($node->getUrl(), '/images/')) {
            return null;
        }

        $alt = '';

        foreach ($node->children() as $child) {
            if ($child instanceof Text) {
                $alt .= $child->getLiteral();
            }
        }

        $image = new HtmlElement('img', [
            'src' => $node->getUrl(),
            'alt' => $alt,
            'loading' => 'lazy',
            'class' => 'rounded-lg ring-1 ring-gray-950/10 dark:ring-white/10',
        ], '', true);

        // A new tab, so a half-filled form behind the slide-over is left alone.
        return new HtmlElement('a', ['href' => $node->getUrl(), 'target' => '_blank', 'title' => 'Open full size'], $image);
    }
}
