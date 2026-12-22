<?php
/*
plugin_name: Djebel FAQ
plugin_uri: https://djebel.com/plugins/djebel-faq
description: Minimalistic FAQ plugin with collapsible items. Supports custom FAQ data with title, content, and auto-generated IDs.
version: 1.0.0
load_priority:20
tags: faq, accordion, help, support
stable_version: 1.0.0
min_php_ver: 5.6
min_dj_app_ver: 1.0.0
tested_with_dj_app_ver: 1.0.0
author_name: Svetoslav Marinov (Slavi)
company_name: Orbisius
author_uri: https://orbisius.com
text_domain: djebel-faq
license: gpl2
requires: djebel-markdown
*/

$obj = new Djebel_Faq_Plugin();

class Djebel_Faq_Plugin
{
    // Sort field when the site sets none. Items ship as NNN-slug.md, so the file name
    // carries the author's intended order without any front matter.
    const SORT_BY_DEFAULT = 'file';

    // Appended after the configured sort field. Two items that tie on that field - or
    // don't carry it at all - keep falling through these until one of them orders them,
    // so a missing, unknown or duplicated sort value never leaves the list arbitrary.
    const SORT_FALLBACK_FIELDS = [ 'sort_order', 'file', 'title', ];

    // The HTML an answer may keep. A site's filter can take tags out of it, never add one.
    const ALLOWED_TAGS = [ 'p', 'br', 'strong', 'em', 'u', 'ul', 'ol', 'li', 'a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'code', 'pre', ];

    private $plugin_id = 'djebel-faq';
    private $current_collection_id;

    // Memos, filled by getSortBy() / getSortFields() on first call.
    private $sort_by = '';
    private $sort_fields = [];

    public function __construct()
    {
        $shortcode_obj = Dj_App_Shortcode::getInstance();
        $shortcode_obj->addShortcode('djebel-faq', [ $this, 'renderFaq' ]);
    }

    /**
     * Prints one collection of answers for the [djebel-faq] shortcode. The app.plugin.faq.params
     * filter gets the shortcode's params, so a site can set a default for every page. The actions
     * app.plugin.faq.list_start and app.plugin.faq.list_end print inside the list, before and
     * after the answers.
     * @param array $params title, align, render_title, id
     * @return string|void a comment when the collection has no answers
     */
    public function renderFaq($params = [])
    {
        $filtered_params = Dj_App_Hooks::applyFilter('app.plugin.faq.params', $params);

        if (is_array($filtered_params)) {
            $params = $filtered_params;
        }

        $title = empty($params['title']) ? 'Frequently Asked Questions' : $params['title'];
        $title = Dj_App_String_Util::trim($title);

        $align = empty($params['align']) ? 'left' : $params['align'];
        $align = Dj_App_String_Util::trim($align);

        $render_title = empty($params['render_title']) ? 0 : 1;
        $has_custom_title = !empty($params['title']);
        $faq_data = $this->getFaqData($params);
        
        if (empty($faq_data)) {
            return '<!-- No FAQ data available -->';
        }

        $list_ctx = [ 'params' => $params, 'faq_data' => $faq_data, ];
        $this->renderAssets($list_ctx);

        ?>

        <div class="djebel-plugin-faq-container align-<?php echo dj_esc_attr($align); ?>">
            <?php if ($has_custom_title || $render_title) : ?>
                <h2 class="djebel-plugin-faq-title"><?php echo dj_esc($title); ?></h2>
            <?php endif; ?>

            <div class="djebel-plugin-faq-list">
                <?php Dj_App_Hooks::doAction('app.plugin.faq.list_start', $list_ctx); ?>

                <?php foreach ($faq_data as $faq) :
                    $faq_id = empty($faq['id']) ? '' : $faq['id'];
                    $faq_title = empty($faq['title']) ? '' : $faq['title'];

                    // Already sanitized in generateFaqData, before caching.
                    $content = empty($faq['content']) ? '' : $faq['content'];
                    ?>
                    <div class="djebel-plugin-faq-item" data-faq-id="<?php echo dj_esc_attr($faq_id); ?>">
                        <button class="djebel-plugin-faq-question" type="button" aria-expanded="false">
                            <span><?php echo dj_esc($faq_title); ?></span>
                            <span class="djebel-plugin-faq-icon">+</span>
                        </button>
                        <div class="djebel-plugin-faq-answer">
                            <div class="djebel-plugin-faq-answer-content"><?php echo $content; ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>

                <?php Dj_App_Hooks::doAction('app.plugin.faq.list_end', $list_ctx); ?>
            </div>
        </div>
        <?php
    }

    /**
     * Emits the accordion CSS and JS. Guarded by a static so a page carrying several
     * FAQ shortcodes ships one copy instead of one per shortcode - the JS binds every
     * .djebel-plugin-faq-item on the page, so a second copy would only re-bind them.
     * The script defers to DOMContentLoaded, so emitting it ahead of the markup is fine.
     * The app.plugin.faq.print_assets filter is asked for every FAQ on the page, with the
     * shortcode's params: an off word (0, false, 'no', 'off') keeps this plugin's CSS and JS out,
     * for a site that ships its own. Anything else, a forgotten return included, prints them.
     * @param array $ctx params, faq_data
     * @return bool whether anything was emitted
     */
    public function renderAssets($ctx = [])
    {
        static $rendered = false;

        $print_assets = Dj_App_Hooks::applyFilter('app.plugin.faq.print_assets', true, $ctx);

        if (Dj_App_Util::isDisabled($print_assets)) {
            return false;
        }

        if ($rendered) {
            return false;
        }

        $rendered = true;
        ?>
        <style>
        .djebel-plugin-faq-container {
            max-width: 800px;
            margin: 0 auto;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        }
        
        .djebel-plugin-faq-container.align-left {
            margin-left: 0;
            margin-right: auto;
        }
        
        .djebel-plugin-faq-container.align-right {
            margin-left: auto;
            margin-right: 0;
        }
        
        .djebel-plugin-faq-container.align-center {
            margin-left: auto;
            margin-right: auto;
        }
        
        .djebel-plugin-faq-title {
            font-size: 1.5rem;
            font-weight: 600;
            margin-bottom: 1.5rem;
            color: #1f2937;
            text-align: center;
        }
        
        .djebel-plugin-faq-item {
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            margin-bottom: 0.5rem;
            overflow: hidden;
            background: #ffffff;
            transition: all 0.2s ease;
        }
        
        .djebel-plugin-faq-item:hover {
            border-color: #d1d5db;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }
        
        .djebel-plugin-faq-question {
            width: 100%;
            padding: 1rem 1.25rem;
            background: none;
            border: none;
            text-align: left;
            cursor: pointer;
            font-size: 1rem;
            font-weight: 500;
            color: #374151;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: background-color 0.2s ease;
        }
        
        .djebel-plugin-faq-question:hover {
            background-color: #f9fafb;
        }
        
        .djebel-plugin-faq-question:focus {
            outline: 2px solid #3b82f6;
            outline-offset: -2px;
        }
        
        .djebel-plugin-faq-icon {
            width: 20px;
            height: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            font-weight: bold;
            color: #6b7280;
            transition: transform 0.2s ease;
            flex-shrink: 0;
            margin-left: 1rem;
        }
        
        .djebel-plugin-faq-item.active .djebel-plugin-faq-icon {
            transform: rotate(45deg);
        }
        
        /* The open row grows to whatever the answer actually is (0fr -> 1fr), so there is
           no height ceiling that could cut a long answer off. A browser that can't animate
           to fr units toggles instantly instead - it still never clips. */
        .djebel-plugin-faq-answer {
            display: grid;
            grid-template-rows: 0fr;
            overflow: hidden;
            transition: grid-template-rows 0.3s ease;
            background-color: #f9fafb;
        }

        .djebel-plugin-faq-answer-content {
            /* A grid item keeps its content height without this, so the row can't collapse. */
            min-height: 0;
            padding: 0 1.25rem;
            color: #4b5563;
            line-height: 1.6;
        }

        /* The space under an answer. As padding it would stay open on a closed answer and show a
           strip of the text. */
        .djebel-plugin-faq-answer-content::after {
            content: '';
            display: block;
            height: 1rem;
        }

        .djebel-plugin-faq-item.active .djebel-plugin-faq-answer {
            grid-template-rows: 1fr;
        }
        
        @media (max-width: 640px) {
            .djebel-plugin-faq-container {
                margin: 0 1rem;
            }
            
            .djebel-plugin-faq-question {
                padding: 0.875rem 1rem;
                font-size: 0.9rem;
            }
            
            .djebel-plugin-faq-answer-content {
                padding: 0 1rem;
            }

            .djebel-plugin-faq-answer-content::after {
                height: 0.875rem;
            }
        }
        </style>
        <script>
        (function() {
            'use strict';
            
            function initFaq() {
                const faqItems = document.querySelectorAll('.djebel-plugin-faq-item');
                
                if (faqItems.length === 0) {
                    return;
                }
                
                faqItems.forEach(function(item) {
                    const question = item.querySelector('.djebel-plugin-faq-question');
                    const answer = item.querySelector('.djebel-plugin-faq-answer');
                    
                    if (!question || !answer) {
                        return;
                    }
                    
                    question.addEventListener('click', function() {
                        const isActive = item.classList.contains('active');
                        
                        // Close all other items
                        faqItems.forEach(function(otherItem) {
                            if (otherItem !== item) {
                                otherItem.classList.remove('active');
                                const otherQuestion = otherItem.querySelector('.djebel-plugin-faq-question');
                                if (otherQuestion) {
                                    otherQuestion.setAttribute('aria-expanded', 'false');
                                }
                            }
                        });
                        
                        // Toggle current item
                        if (isActive) {
                            item.classList.remove('active');
                            question.setAttribute('aria-expanded', 'false');
                        } else {
                            item.classList.add('active');
                            question.setAttribute('aria-expanded', 'true');
                        }
                    });
                });
            }
            
            // Initialize when DOM is ready
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', initFaq);
            } else {
                initFaq();
            }
        })();
        </script>
        <?php

        return true;
    }

    /**
     * The answers of one collection, from the cache while none of its files changed. The
     * app.plugin.faq.cache_params filter gets how the list is cached, with the collection's id.
     * The list itself is filtered while it is built (app.plugin.faq.data), before its answers are
     * cleaned and cached; there is no filter over the list returned here, since one would come
     * after the cleaning.
     * @param array $params id: the collection
     * @return array
     */
    public function getFaqData($params = [])
    {
        $collection_id = empty($params['id']) ? '' : $params['id'];
        $collection_id = Dj_App_String_Util::trim($collection_id);
        $this->current_collection_id = Dj_App_String_Util::formatSlug($collection_id);

        // Read it back through the getter so an omitted id lands on the same fallback
        // every caller gets, instead of each method carrying its own copy of it.
        $collection_id = $this->getCurrentCollectionId();

        // The folder lookup below gets the id the getter settled on, not the one the shortcode gave
        $params['id'] = $collection_id;

        // What gets cached is the SORTED list, so the sort field belongs in the key —
        // otherwise changing it keeps serving the previous order until the entry expires.
        $sort_by = $this->getSortBy();
        $cache_key = $this->plugin_id . '-' . $collection_id . '-' . $sort_by;
        $cache_params = ['plugin' => $this->plugin_id, 'ttl' => 8 * 60 * 60]; // 8 hours

        $options_obj = Dj_App_Options::getInstance();

        $cache_faq = $options_obj->get('plugins.djebel-faq.cache');
        $cache_faq = !Dj_App_Util::isDisabled($cache_faq); // if not explicitly disabled.
        $cache_params['enabled'] = $cache_faq;

        $cache_ctx = [ 'collection_id' => $collection_id, ];
        $filtered_cache_params = Dj_App_Hooks::applyFilter('app.plugin.faq.cache_params', $cache_params, $cache_ctx);

        if (is_array($filtered_cache_params)) {
            $cache_params = $filtered_cache_params;
        }

        // Set after the filter: this plugin's list is never read from or written to another one's files
        $cache_params['plugin'] = $this->plugin_id;

        // Taken before the files are read, so one edited in between is seen on the next visit. This
        // file counts too: an update of the plugin can change what it makes of the same answers.
        if (!empty($cache_params['enabled'])) {
            $source_files = $this->getSourceFiles($params);
            $source_files[] = __FILE__;
            $cache_params['stamp'] = Dj_App_File_Util::generateFilesStamp($source_files);
        }

        // Try to get from cache
        $cached_data = Dj_App_Cache::get($cache_key, $cache_params);

        if (!empty($cached_data)) {
            return $cached_data;
        }

        // Generate fresh data
        $faq_data = $this->generateFaqData($params);

        // Save to cache
        Dj_App_Cache::set($cache_key, $faq_data, $cache_params);

        return $faq_data;
    }
    
    /**
     * The files a collection's answers are in: markdown first, then JSON where a site asks for it.
     * @param array $params Optional params with 'id' for collection
     * @return array
     */
    public function getSourceFiles($params = [])
    {
        $data_dir = $this->getDataDirectory($params);

        if (!is_dir($data_dir)) {
            return [];
        }

        // Scan for markdown files
        $source_files = glob($data_dir . '/*.md');

        $scan_for_json_files = Dj_App_Hooks::applyFilter('app.plugin.faq.scan_for_json', false);

        if ($scan_for_json_files) { // Scan for JSON files (backward compatibility)
            $json_files = glob($data_dir . '/*.json');
            $source_files = array_merge($source_files, $json_files);
        }

        return $source_files;
    }

    /**
     * Generate FAQ data by scanning data directory for markdown/json files
     * @param array $params Optional params with 'id' for collection
     * @return array
     */
    public function generateFaqData($params = [])
    {
        $faq_data = [];
        $source_files = $this->getSourceFiles($params);

        foreach ($source_files as $file) {
            $ext = Dj_App_File_Util::getExt($file);

            if ($ext == 'json') {
                $faq_item = $this->loadFaqFromJson($file);
            } else {
                $faq_item = $this->loadFaqFromMarkdown($file);
            }

            if ($faq_item) {
                $faq_data[] = $faq_item;
            }
        }

        usort($faq_data, [ $this, 'sortFaqItems' ]);

        // Allow filtering of FAQ data
        $faq_data = Dj_App_Hooks::applyFilter('app.plugin.faq.data', $faq_data);

        // Sanitized here, not at render: this result is what gets cached, so the
        // strip_tags + preg_replace pass runs once per cache fill instead of on every
        // request. Runs after the data filter so hooked-in content is covered too.
        foreach ($faq_data as $idx => $faq_item) {
            if (empty($faq_item['content'])) {
                continue;
            }

            $faq_data[$idx]['content'] = $this->sanitizeContent($faq_item['content']);
        }

        return $faq_data;
    }

    /**
     * This plugin's cache directory. Resolved on first call and memoized, so a request
     * that never reaches the cache dir never pays for resolving it.
     *
     * @return string
     */
    public function getCacheDir()
    {
        static $cache_dir = null;

        if (is_null($cache_dir)) {
            $dir_params = [ 'plugin' => $this->plugin_id, ];
            $cache_dir = Dj_App_Util::getCoreCacheDir($dir_params);
        }

        return $cache_dir;
    }

    /**
     * Get data directory path for a FAQ collection
     * Checks public dir first, falls back to private dir
     * Without an explicit id it uses the collection being rendered.
     * The app.plugin.faq.data_dir filter gets the folder with the collection's id.
     * @param array $params Optional params with 'id' for collection
     * @return string
     */
    public function getDataDirectory($params = [])
    {
        $collection_id = empty($params['id']) ? $this->getCurrentCollectionId() : $params['id'];
        $collection_id = Dj_App_String_Util::trim($collection_id);
        $formatted_id = Dj_App_String_Util::formatSlug($collection_id);

        $plugin_params = [ 'plugin' => $this->plugin_id, ];

        // Check public data dir first (dj-content/data/app/plugins/)
        $public_data_dir = Dj_App_Util::getContentDataDir($plugin_params) . '/' . $formatted_id;

        if (is_dir($public_data_dir)) {
            $data_dir = $public_data_dir;
        } else {
            // Fall back to private data dir (.ht_djebel/data/app/plugins/)
            $data_dir = Dj_App_Util::getCorePrivateDataDir($plugin_params) . '/' . $formatted_id;
        }

        $dir_ctx = [ 'collection_id' => $formatted_id, ];
        $filtered_data_dir = Dj_App_Hooks::applyFilter('app.plugin.faq.data_dir', $data_dir, $dir_ctx);

        // Anything but a folder name keeps the plugin's own
        if (!empty($filtered_data_dir) && is_string($filtered_data_dir)) {
            $data_dir = $filtered_data_dir;
        }

        return $data_dir;
    }
    
    /**
     * Get the current FAQ collection ID. The app.plugin.faq.collection_id filter gets it, and what
     * comes back is made a slug, which keeps it one folder name inside the collections.
     * @return string
     */
    public function getCurrentCollectionId()
    {
        $collection_id = empty($this->current_collection_id) ? 'default' : $this->current_collection_id;
        $filtered_collection_id = Dj_App_Hooks::applyFilter('app.plugin.faq.collection_id', $collection_id);

        if (empty($filtered_collection_id) || !is_scalar($filtered_collection_id)) {
            return $collection_id;
        }

        $filtered_collection_id = Dj_App_String_Util::formatSlug($filtered_collection_id);

        // A listener's id with nothing left once cleaned keeps the plugin's own
        $collection_id = empty($filtered_collection_id) ? $collection_id : $filtered_collection_id;

        return $collection_id;
    }
    
    /**
     * Load FAQ item from a JSON file
     * @param string $file Path to .json file
     * @return array|null FAQ data array or null if invalid
     */
    public function loadFaqFromJson($file)
    {
        if (!file_exists($file)) {
            $result = null;
            return $result;
        }

        $read_result = Dj_App_File_Util::read($file);

        if ($read_result->isError() || empty($read_result->output)) {
            $result = null;
            return $result;
        }

        $json_content = $read_result->output;

        $data = Dj_App_String_Util::jsonDecode($json_content);

        if (empty($data)) {
            $result = null;
            return $result;
        }

        if (empty($data['meta']) || empty($data['data'])) {
            $result = null;
            return $result;
        }

        $meta = $data['meta'];
        $faq_data = $data['data'];

        // Only return active FAQs
        if (empty($meta['status']) || $meta['status'] !== 'active') {
            $result = null;
            return $result;
        }

        $hash_id = $this->getHash($meta);
        $title = empty($meta['title']) ? '' : $meta['title'];
        $content = empty($faq_data['content']) ? '' : $faq_data['content'];
        $creation_date = empty($meta['creation_date']) ? '' : $meta['creation_date'];
        $last_modified = empty($meta['last_modified']) ? '' : $meta['last_modified'];
        $sort_order = empty($meta['sort_order']) ? 0 : $meta['sort_order'];
        $category = empty($meta['category']) ? 'general' : $meta['category'];
        $tags = empty($faq_data['tags']) ? [] : $faq_data['tags'];
        $related_faqs = empty($faq_data['related_faqs']) ? [] : $faq_data['related_faqs'];

        $result = [
            'id' => $hash_id,
            'title' => $title,
            'content' => $content,
            'creation_date' => $creation_date,
            'last_modified' => $last_modified,
            'sort_order' => $sort_order,
            'category' => $category,
            'tags' => $tags,
            'related_faqs' => $related_faqs,
            'file' => $file,
        ];

        $item_ctx = [ 'file' => $file, 'ext' => 'json', 'meta' => $meta, ];
        $result = $this->filterFaqItem($result, $item_ctx);

        return $result;
    }

    /**
     * Loads FAQ data from a Markdown file with frontmatter.
     *
     * @param string $file Path to .md file
     * @return array|null FAQ data array or null if invalid
     */
    public function loadFaqFromMarkdown($file)
    {
        if (!file_exists($file)) {
            $result = null;
            return $result;
        }

        // Parse frontmatter via markdown plugin (it reads the file from $ctx)
        $ctx = [
            'file' => $file,
            'full' => 1,
        ];

        $parse_res = Dj_App_Hooks::applyFilter('app.plugins.markdown.parse_front_matter', '', $ctx);

        if (!is_object($parse_res) || $parse_res->isError()) {
            $result = null;
            return $result;
        }

        $meta = $parse_res->meta;
        $content = $parse_res->content;

        // Only return active FAQs (default to active if not specified)
        $status = empty($meta['status']) ? 'active' : $meta['status'];

        if ($status !== 'active') {
            $result = null;
            return $result;
        }

        // Convert markdown to HTML via hook
        $ctx = [
            'source' => 'djebel-faq',
            'file' => $file,
            'full' => 1,
        ];

        $html_content = Dj_App_Hooks::applyFilter('app.plugins.markdown.convert_markdown', $content, $ctx);

        // Fallback to raw content if no markdown processor registered
        if (empty($html_content)) {
            $html_content = $content;
        }

        $hash_id = $this->getHash($meta);
        $title = empty($meta['title']) ? '' : $meta['title'];
        $creation_date = empty($meta['creation_date']) ? '' : $meta['creation_date'];
        $last_modified = empty($meta['last_modified']) ? '' : $meta['last_modified'];
        $sort_order = empty($meta['sort_order']) ? 0 : $meta['sort_order'];
        $sort_order = (int) $sort_order;
        $category = empty($meta['category']) ? 'general' : $meta['category'];
        $tags = empty($meta['tags']) ? [] : $meta['tags'];
        $tags = (array) $tags;
        $related_faqs = empty($meta['related_faqs']) ? [] : $meta['related_faqs'];
        $related_faqs = (array) $related_faqs;

        $result = [
            'id' => $hash_id,
            'title' => $title,
            'content' => $html_content,
            'creation_date' => $creation_date,
            'last_modified' => $last_modified,
            'sort_order' => $sort_order,
            'category' => $category,
            'tags' => $tags,
            'related_faqs' => $related_faqs,
            'file' => $file,
        ];

        $item_ctx = [ 'file' => $file, 'ext' => 'md', 'meta' => $meta, ];
        $result = $this->filterFaqItem($result, $item_ctx);

        return $result;
    }

    /**
     * Runs one answer, as a file gave it, through the app.plugin.faq.item filter. $ctx carries the
     * file, its extension and its whole front matter, which holds the fields the item leaves out.
     * The answer's text is cleaned later with the rest of the list, after this filter.
     * @param array $item the answer
     * @param array $ctx file, ext, meta
     * @return array|null the answer, or null when a listener returned an empty array to leave it out
     */
    public function filterFaqItem($item, $ctx = [])
    {
        $filtered_item = Dj_App_Hooks::applyFilter('app.plugin.faq.item', $item, $ctx);

        // Anything but an array keeps the answer as the file gave it
        if (!is_array($filtered_item)) {
            return $item;
        }

        $item = empty($filtered_item) ? null : $filtered_item;

        return $item;
    }

    /**
     * Get hash ID from FAQ metadata with fallback support. The app.plugin.faq.hash filter gets
     * it with the front matter.
     *
     * @param array $meta Front matter metadata
     * @return string Hash ID from metadata, empty if not found
     */
    public function getHash($meta = [])
    {
        $hash_id = empty($meta['hash_id']) ? '' : $meta['hash_id'];

        if (empty($hash_id)) {
            $hash_id = empty($meta['hash']) ? '' : $meta['hash'];
        }

        if (empty($hash_id)) {
            $hash_id = empty($meta['id']) ? '' : $meta['id'];
        }

        $hash_ctx = [ 'meta' => $meta, ];
        $filtered_hash_id = Dj_App_Hooks::applyFilter('app.plugin.faq.hash', $hash_id, $hash_ctx);

        // Anything but a text or a whole number keeps the plugin's own
        if (is_string($filtered_hash_id) || is_int($filtered_hash_id)) {
            $hash_id = (string) $filtered_hash_id;
        }

        return $hash_id;
    }

    /**
     * The field the sort compares on first. Reads plugins.djebel-faq.sort_by, falls back
     * to SORT_BY_DEFAULT, and is filterable via app.plugin.faq.sort_by. Memoized, so the
     * option lookup and the filter run once per request.
     *
     * @return string
     */
    public function getSortBy()
    {
        if (!empty($this->sort_by)) {
            return $this->sort_by;
        }

        $options_obj = Dj_App_Options::getInstance();
        $sort_by = $options_obj->get('plugins.djebel-faq.sort_by', self::SORT_BY_DEFAULT);
        $sort_by = Dj_App_String_Util::trim($sort_by);
        $sort_by = Dj_App_Hooks::applyFilter('app.plugin.faq.sort_by', $sort_by);

        // A listener clearing it would leave the chain headed by an empty field name.
        if (empty($sort_by)) {
            $sort_by = self::SORT_BY_DEFAULT;
        }

        $this->sort_by = $sort_by;

        return $this->sort_by;
    }

    /**
     * The field the sort compares on first, followed by the fallback fields that break
     * ties and cover items that don't carry it.
     *
     * Filterable via app.plugin.faq.sort_fields, so a site can reorder the chain, add its
     * own front-matter field, or replace it outright; a listener returning anything
     * unusable is ignored rather than left to break the sort. Memoized, so the filter
     * runs once per request rather than on every comparison.
     *
     * @return array Sort field names, most significant first
     */
    public function getSortFields()
    {
        if (!empty($this->sort_fields)) {
            return $this->sort_fields;
        }

        $sort_by = $this->getSortBy();

        // array_unique keeps the first occurrence, so the configured field stays the
        // primary sort even when it repeats in the fallback list.
        $sort_fields = [ $sort_by, ];
        $sort_fields = array_merge($sort_fields, self::SORT_FALLBACK_FIELDS);
        $sort_fields = array_unique($sort_fields);

        $ctx = [ 'sort_by' => $sort_by, ];

        $filtered_sort_fields = Dj_App_Hooks::applyFilter('app.plugin.faq.sort_fields', $sort_fields, $ctx);

        if (!empty($filtered_sort_fields) && is_array($filtered_sort_fields)) {
            $sort_fields = $filtered_sort_fields;
        }

        $this->sort_fields = $sort_fields;

        return $this->sort_fields;
    }

    /**
     * Reads one FAQ item's value for a sort field, normalized so it can be compared:
     * a file becomes its base name, a date becomes a timestamp. The app.plugin.faq.sort_value
     * filter gets that value with the item and the field.
     *
     * @param array $item FAQ item
     * @param string $field Field name to read
     * @return mixed Comparable value, or '' when the field is absent or unusable
     */
    public function getSortValue($item, $field)
    {
        // isset() (not empty()) so a real zero - sort_order: 0 - stays a value, not a miss.
        if (!isset($item[$field])) {
            $val = '';
        } elseif ($field == 'file') {
            $val = Dj_App_File_Util::getBasename($item[$field]);
        } elseif ($field == 'creation_date' || $field == 'last_modified') {
            $ts = strtotime($item[$field]);

            // An unparsable date orders nothing - report it as absent instead.
            $val = empty($ts) ? '' : $ts;
        } else {
            $val = $item[$field];
        }

        $sort_ctx = [ 'item' => $item, 'field' => $field, ];
        $filtered_val = Dj_App_Hooks::applyFilter('app.plugin.faq.sort_value', $val, $sort_ctx);

        // Anything but a text or a number keeps the plugin's own; '' still means the item has none
        if (is_string($filtered_val) || is_int($filtered_val) || is_float($filtered_val)) {
            $val = $filtered_val;
        }

        return $val;
    }

    /**
     * Sort callback for FAQ items. Compares on the configured field first, then walks
     * the fallback fields, so the order stays stable and predictable whether the site
     * set plugins.djebel-faq.sort_by or not - and even when it names a field the items
     * don't carry. The app.plugin.faq.compare filter gets the answer with both items.
     *
     * @param array $a First FAQ item
     * @param array $b Second FAQ item
     * @return int
     */
    public function sortFaqItems($a, $b)
    {
        $sort_fields = $this->getSortFields();
        $result = 0;

        foreach ($sort_fields as $field) {
            $val_a = $this->getSortValue($a, $field);
            $val_b = $this->getSortValue($b, $field);

            // Strict === here: '' is the absent marker, and a real 0 must not match it.
            if ($val_a === '' && $val_b === '') {
                continue;
            }

            // An item carrying the field wins over one that doesn't.
            if ($val_a === '') {
                $result = 1;
                break;
            }

            if ($val_b === '') {
                $result = -1;
                break;
            }

            if (is_numeric($val_a) && is_numeric($val_b)) {
                // Compared, not subtracted - a fractional difference truncates to 0.
                if ($val_a < $val_b) {
                    $result = -1;
                    break;
                }

                if ($val_b < $val_a) {
                    $result = 1;
                    break;
                }

                continue;
            }

            $diff = strcasecmp($val_a, $val_b);

            if ($diff != 0) {
                $result = $diff;
                break;
            }
        }

        $compare_ctx = [ 'item_a' => $a, 'item_b' => $b, ];
        $filtered_result = Dj_App_Hooks::applyFilter('app.plugin.faq.compare', $result, $compare_ctx);

        // Anything but a whole number keeps the plugin's own order
        if (is_int($filtered_result)) {
            $result = $filtered_result;
        }

        return $result;
    }

    /**
     * Sanitize FAQ content, allowing safe HTML tags. The app.plugin.faq.allowed_tags filter gets
     * the tag names with the content in its context, and what it returns is matched against
     * ALLOWED_TAGS: a tag can be taken out, never added.
     * @param string $content Raw HTML content
     * @return string Sanitized content
     */
    public function sanitizeContent($content)
    {
        if (empty($content)) {
            return '';
        }

        $allowed_tags = self::ALLOWED_TAGS;
        $tags_ctx = [ 'content' => $content, ];
        $filtered_tags = Dj_App_Hooks::applyFilter('app.plugin.faq.allowed_tags', $allowed_tags, $tags_ctx);

        if (is_array($filtered_tags)) {
            $allowed_tags = array_intersect($allowed_tags, $filtered_tags);
        }

        // Allow safe HTML tags for FAQ content
        $allowed_tags_str = '';

        if (!empty($allowed_tags)) {
            $allowed_tags_str = implode('><', $allowed_tags);
            $allowed_tags_str = '<' . $allowed_tags_str . '>';
        }

        // Strip potentially dangerous tags and attributes
        $content = strip_tags($content, $allowed_tags_str);

        // Additional security: remove any javascript: or data: attributes
        if (strpos($content, ' on') !== false) {
            $content = preg_replace('#\s*on\w+\s*=\s*["\'][^"\']*["\']#si', '', $content);
        }

        if (stripos($content, 'javascript:') !== false) {
            $content = preg_replace('#\s*javascript\s*:#si', '', $content);
        }

        if (stripos($content, 'data:') !== false) {
            $content = preg_replace('#\s*data\s*:#si', '', $content);
        }

        $content = Dj_App_String_Util::trim($content);

        return $content;
    }
}