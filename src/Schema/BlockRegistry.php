<?php

namespace Plugins\G7\Builder\Schema;

use InvalidArgumentException;
use Plugins\G7\Builder\Schema\Blocks\BlockType;
use Plugins\G7\Builder\Schema\Blocks\ButtonBlock;
use Plugins\G7\Builder\Schema\Blocks\CtaBlock;
use Plugins\G7\Builder\Schema\Blocks\FaqBlock;
use Plugins\G7\Builder\Schema\Blocks\GalleryBlock;
use Plugins\G7\Builder\Schema\Blocks\GridBlock;
use Plugins\G7\Builder\Schema\Blocks\HeroBlock;
use Plugins\G7\Builder\Schema\Blocks\HtmlBlock;
use Plugins\G7\Builder\Schema\Blocks\ImageBlock;
use Plugins\G7\Builder\Schema\Blocks\PopularBlock;
use Plugins\G7\Builder\Schema\Blocks\RecentBlock;
use Plugins\G7\Builder\Schema\Blocks\SliderBlock;
use Plugins\G7\Builder\Schema\Blocks\SocialBlock;
use Plugins\G7\Builder\Schema\Blocks\SpacerBlock;
use Plugins\G7\Builder\Schema\Blocks\StatsBlock;
use Plugins\G7\Builder\Schema\Blocks\TextBlock;
use Plugins\G7\Builder\Schema\Blocks\TickerBlock;
use Plugins\G7\Builder\Schema\Blocks\MapBlock;
use Plugins\G7\Builder\Schema\Blocks\WebzineBlock;
use Plugins\G7\Builder\Schema\Blocks\YoutubeBlock;

/**
 * Block registry — type name → block declaration.
 *
 * A new block is one file in `Schema/Blocks/` plus one line in {@see defaults()}.
 */
final class BlockRegistry
{
    /** @var array<string, BlockType> */
    private array $types = [];

    /**
     * @param  iterable<BlockType>  $types
     */
    public function __construct(iterable $types)
    {
        foreach ($types as $type) {
            $name = $type->type();

            if (preg_match('/^[a-z][a-z0-9_]{0,31}$/', $name) !== 1) {
                throw new InvalidArgumentException('블록 종류 이름 형식이 틀렸습니다: '.$name);
            }

            if (isset($this->types[$name])) {
                throw new InvalidArgumentException('블록 종류가 겹칩니다: '.$name);
            }

            $this->types[$name] = $type;
        }
    }

    /**
     * The registry of this version.
     */
    public static function defaults(): self
    {
        return new self([
            new TextBlock,
            new RecentBlock,
            new PopularBlock,
            new TickerBlock,
            new HtmlBlock,
            new GalleryBlock,
            new WebzineBlock,
            // landing blocks
            new SpacerBlock,
            new ButtonBlock,
            new ImageBlock,
            new GridBlock,
            new HeroBlock,
            new CtaBlock,
            new StatsBlock,
            new FaqBlock,
            new SocialBlock,
            // media blocks
            new YoutubeBlock,
            new MapBlock,
            new SliderBlock,
        ]);
    }

    public function has(string $type): bool
    {
        return isset($this->types[$type]);
    }

    public function get(string $type): BlockType
    {
        if (! isset($this->types[$type])) {
            throw new InvalidArgumentException('등록되지 않은 블록 종류입니다: '.$type);
        }

        return $this->types[$type];
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->types);
    }
}
