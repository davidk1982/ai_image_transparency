<?php

declare(strict_types=1);

namespace DavidKohr\AiImageTransparency\Service;

use DavidKohr\AiImageTransparency\Constants;
use Doctrine\DBAL\Exception\ConnectionLost;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Cache\Exception\NoSuchCacheGroupException;

/**
 * Flushes the page cache entries tagged with "sys_file_metadata_<uid>" after the AI metadata of a
 * file was written without the DataHandler (ai:scan command, rescan button).
 *
 * The DataHandler flushes the tag "<table>_<uid>" on save by itself. EXT:theme_base tags every
 * page that renders an image with the tag of the file's metadata record.
 */
final class MetaDataPageCacheFlusher
{
    public function __construct(
        private readonly CacheManager $cacheManager,
    ) {}

    /**
     * Flushes the page cache entries of the given sys_file_metadata records.
     *
     * @param array<int, int> $metaDataUids Uids of sys_file_metadata records
     * @throws ConnectionLost when the connection is lost again on the retry
     */
    public function flush(array $metaDataUids): void
    {
        $tags = $this->getCacheTags($metaDataUids);
        if ($tags === []) {
            return;
        }

        try {
            $this->flushTags($tags);
        } catch (ConnectionLost) {
            $this->flushTags($tags);
        }
    }

    /**
     * Returns the unique cache tags of the given sys_file_metadata records.
     *
     * @param array<int, int> $metaDataUids Uids of sys_file_metadata records
     * @return list<string>
     */
    public function getCacheTags(array $metaDataUids): array
    {
        $tags = [];
        foreach ($metaDataUids as $uid) {
            if ($uid > 0) {
                $tags[] = Constants::METADATA_CACHE_TAG_PREFIX . $uid;
            }
        }

        return array_values(array_unique($tags));
    }

    /**
     * @param list<string> $tags
     */
    private function flushTags(array $tags): void
    {
        try {
            $this->cacheManager->flushCachesInGroupByTags(Constants::PAGE_CACHE_GROUP, $tags);
        } catch (NoSuchCacheGroupException) {
        }
    }
}
