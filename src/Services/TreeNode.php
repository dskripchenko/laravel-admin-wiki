<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Services;

use Dskripchenko\LaravelAdminWiki\Models\Page;

final class TreeNode
{
    /**
     * @param  list<TreeNode>  $children
     */
    public function __construct(
        public readonly Page $page,
        public readonly int $depth,
        public readonly array $children,
    ) {}

    /**
     * The node and its descendants, depth first, in tree order.
     *
     * @param  list<TreeNode>  $nodes
     * @return \Generator<int, TreeNode>
     */
    public static function flatten(array $nodes): \Generator
    {
        foreach ($nodes as $node) {
            yield $node;
            yield from self::flatten($node->children);
        }
    }
}
