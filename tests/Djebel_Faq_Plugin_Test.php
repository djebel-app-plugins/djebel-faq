<?php

use PHPUnit\Framework\TestCase;

class Djebel_Faq_Plugin_Test extends TestCase
{
    private $test_dir = '';
    private $original_options = [];
    private $files_read = 0;
    private $last_ctx = [];

    protected function setUp(): void
    {
        $dir_params = [ 'prefix' => 'djebel_faq_test', 'ext' => '', ];
        $this->test_dir = Dj_App_File_Util::generateTempFile($dir_params);

        $options_obj = Dj_App_Options::getInstance();
        $this->original_options = $options_obj->getAll();
        $this->loadHtmlLib();

        Dj_App_Hooks::addFilter('app.config.content_data_dir', [$this, 'filterContentDataDir']);
        Dj_App_Hooks::addFilter('app.cache.dir', [$this, 'filterCacheDir']);
        Dj_App_Hooks::addFilter('app.plugins.markdown.parse_front_matter', [$this, 'filterParseFrontMatter']);
    }

    protected function tearDown(): void
    {
        $options_obj = Dj_App_Options::getInstance();
        $options_obj->setData($this->original_options);

        $is_data_removed = Dj_App_Hooks::removeFilter('app.config.content_data_dir', [$this, 'filterContentDataDir']);
        $is_cache_removed = Dj_App_Hooks::removeFilter('app.cache.dir', [$this, 'filterCacheDir']);
        $is_parser_removed = Dj_App_Hooks::removeFilter('app.plugins.markdown.parse_front_matter', [$this, 'filterParseFrontMatter']);
        $rmdir_res_obj = Dj_App_File_Util::rmdir($this->test_dir);

        $this->assertTrue($is_data_removed, 'the content dir listener came off');
        $this->assertTrue($is_cache_removed, 'the cache dir listener came off');
        $this->assertTrue($is_parser_removed, 'the front matter listener came off');
        $this->assertTrue($rmdir_res_obj->isSuccess(), 'the test dir is removed');
    }

    public function filterContentDataDir($dir)
    {
        $dir = $this->test_dir . '/content';

        return $dir;
    }

    public function filterCacheDir($dir)
    {
        $dir = $this->test_dir . '/cache';

        return $dir;
    }

    /**
     * Stands in for the markdown plugin, which this suite does not load: the file's name is the title
     * and its whole text the answer.
     */
    public function filterParseFrontMatter($content, $ctx = [])
    {
        $this->files_read++;
        $read_res_obj = Dj_App_File_Util::read($ctx['file']);
        $title = basename($ctx['file']);

        $res_obj = new Dj_App_Result();
        $res_obj->meta = [ 'title' => $title, ];
        $res_obj->content = $read_res_obj->output;
        $res_obj->status(true);

        return $res_obj;
    }

    /**
     * Pins that a visitor gets the files as they are now while the cache is on: an answer that was
     * edited, one that was added and one that was deleted all show on the next visit.
     */
    public function testGetFaqDataFollowsTheFiles()
    {
        $faq_obj = new Djebel_Faq_Plugin();
        $first_file = $this->writeFaq('010-first.md', '<p>Стар отговор</p>');

        $contents = $this->getContents($faq_obj);
        $this->assertSame([ '<p>Стар отговор</p>', ], $contents);

        $edited_file = $this->writeFaq('010-first.md', '<p>Нов, по-дълъг отговор</p>');
        $this->assertSame($first_file, $edited_file);

        $contents = $this->getContents($faq_obj);
        $this->assertSame([ '<p>Нов, по-дълъг отговор</p>', ], $contents, 'an edited answer');

        $second_file = $this->writeFaq('020-second.md', '<p>Two</p>');

        $contents = $this->getContents($faq_obj);
        $this->assertCount(2, $contents, 'an added answer');

        $delete_res_obj = Dj_App_File_Util::delete($first_file);
        $this->assertTrue($delete_res_obj->isSuccess());

        $contents = $this->getContents($faq_obj);
        $this->assertSame([ '<p>Two</p>', ], $contents, 'a deleted answer');

        $delete_res_obj = Dj_App_File_Util::delete($second_file);
        $this->assertTrue($delete_res_obj->isSuccess());

        $contents = $this->getContents($faq_obj);
        $this->assertEmpty($contents, 'the last answer deleted');
    }

    /**
     * Pins that the cache still does its job: while no file changes the files are read once, however
     * often the list is asked for. Switched off, every call reads them and nothing is stored, so the
     * first call after it is back on reads them too.
     */
    public function testGetFaqDataReadsTheFilesOnceWhileNothingChanged()
    {
        $faq_obj = new Djebel_Faq_Plugin();
        $faq_file = $this->writeFaq('010-first.md', '<p>One</p>');
        $this->assertFileExists($faq_file);

        $options_obj = Dj_App_Options::getInstance();
        $off_options = $options_obj->parseBuffer("[plugins]\ndjebel-faq.cache = 0\n");
        $options_obj->setData($off_options);

        $first_contents = $this->getContents($faq_obj);
        $second_contents = $this->getContents($faq_obj);
        $this->assertSame([ '<p>One</p>', ], $first_contents);
        $this->assertSame($first_contents, $second_contents);
        $this->assertSame(2, $this->files_read, 'the cache is off');

        $options_obj->setData($this->original_options);
        $first_contents = $this->getContents($faq_obj);
        $second_contents = $this->getContents($faq_obj);
        $this->assertSame([ '<p>One</p>', ], $first_contents);
        $this->assertSame($first_contents, $second_contents);
        $this->assertSame(3, $this->files_read, 'the cache is on');
    }

    public function filterScanForJson($scan_for_json_files)
    {
        $scan_for_json_files = true;

        return $scan_for_json_files;
    }

    /**
     * Pins that answers in JSON files are listed only on a site that asks for them, and follow their
     * files like the markdown ones.
     */
    public function testGetFaqDataReadsJsonFilesOnlyWhenAsked()
    {
        $faq_obj = new Djebel_Faq_Plugin();
        $md_file = $this->writeFaq('010-first.md', '<p>One</p>');
        $json_file = $this->writeFaq('020-second.json', '{"meta": {"status": "active", "title": "B"}, "data": {"content": "<p>Две</p>"}}');
        $this->assertFileExists($md_file);
        $this->assertFileExists($json_file);

        $contents = $this->getContents($faq_obj);
        $this->assertSame([ '<p>One</p>', ], $contents);

        Dj_App_Hooks::addFilter('app.plugin.faq.scan_for_json', [$this, 'filterScanForJson']);

        try {
            $asked_contents = $this->getContents($faq_obj);
            $edited_file = $this->writeFaq('020-second.json', '{"meta": {"status": "active", "title": "B"}, "data": {"content": "<p>Две и половина</p>"}}');
            $edited_contents = $this->getContents($faq_obj);
        } finally {
            $is_json_removed = Dj_App_Hooks::removeFilter('app.plugin.faq.scan_for_json', [$this, 'filterScanForJson']);
        }

        $this->assertTrue($is_json_removed, 'the JSON listener came off');
        $this->assertSame($json_file, $edited_file);
        $this->assertSame([ '<p>One</p>', '<p>Две</p>', ], $asked_contents);
        $this->assertSame([ '<p>One</p>', '<p>Две и половина</p>', ], $edited_contents);
    }

    public function filterAllowedTagsWithScript($allowed_tags, $ctx = [])
    {
        $this->last_ctx = $ctx;
        $allowed_tags = [ 'p', 'script', ];

        return $allowed_tags;
    }

    /**
     * Pins that a site's filter can take tags out of an answer and never add one: the answer keeps
     * its paragraph, loses its bold text's tag, and its script still goes.
     */
    public function testSanitizeContentKeepsOnlyTheTagsAFilterLeavesIn()
    {
        $faq_obj = new Djebel_Faq_Plugin();
        $content = '<p>One <strong>two</strong></p><script>alert(1)</script>';

        Dj_App_Hooks::addFilter('app.plugin.faq.allowed_tags', [$this, 'filterAllowedTagsWithScript']);

        try {
            $sanitized_content = $faq_obj->sanitizeContent($content);
        } finally {
            $is_removed = Dj_App_Hooks::removeFilter('app.plugin.faq.allowed_tags', [$this, 'filterAllowedTagsWithScript']);
        }

        $this->assertTrue($is_removed, 'the allowed tags listener came off');
        $this->assertSame('<p>One two</p>', $sanitized_content);
        $this->assertSame($content, $this->last_ctx['content']);
    }

    /**
     * Pins that an answer keeps its words, its links and its code, whatever they say: "data:" and
     * "on = " are text there, and __site_url__ is filled in later, when the page is printed.
     */
    public function testSanitizeContentKeepsTheAnswersText()
    {
        $faq_obj = new Djebel_Faq_Plugin();

        $contents = [
            '<p><a href="__site_url__/contact">Contact</a></p>',
            '<p>We keep this data: your name. A javascript: link is refused.</p>',
            '<p>Set the timeout on = "5" и <strong>запази</strong>.</p>',
            '<p><a href="/contact" title="Write to us">Contact</a> or <a href="https://example.com/?a=1&amp;b=2">read more</a></p>',
            '<pre><code class="language-php">$is_on = 1 &lt; 2;</code></pre>',
            '<h3>Steps</h3><ul><li>One</li></ul><ol><li><em>Two</em></li></ol><blockquote><p><u>Three</u></p></blockquote>',
        ];

        foreach ($contents as $content) {
            $sanitized_content = $faq_obj->sanitizeContent($content);

            $this->assertSame($content, $sanitized_content);
        }
    }

    /**
     * Pins that nothing that can run stays in an answer, in spellings that get past a search for
     * the usual one.
     */
    public function testSanitizeContentTakesOutWhatCanRun()
    {
        $faq_obj = new Djebel_Faq_Plugin();

        $expected_contents = [
            '<p onclick=alert(1)>x</p>' => '<p>x</p>',
            "<p\tonclick=\"alert(1)\">x</p>" => '<p>x</p>',
            '<a href="/x"/onclick="alert(1)">x</a>' => '<a href="/x">x</a>',
            '<a href="java&#115;cript:alert(1)">x</a>' => '<a>x</a>',
            '<a href="jajavascript:vascript:alert(1)">x</a>' => '<a>x</a>',
            '<p>One</p><img src=x onerror=alert(1)>' => '<p>One</p>',
        ];

        foreach ($expected_contents as $content => $expected_content) {
            $sanitized_content = $faq_obj->sanitizeContent($content);

            $this->assertSame($expected_content, $sanitized_content);
        }
    }

    public function filterCompareReversed($result, $ctx = [])
    {
        $result = -$result;

        return $result;
    }

    /**
     * Pins that a site's filter has the last word on the order of the answers.
     */
    public function testSortFaqItemsLetsAFilterReverseTheOrder()
    {
        $faq_obj = new Djebel_Faq_Plugin();
        $first_file = $this->writeFaq('010-first.md', '<p>One</p>');
        $second_file = $this->writeFaq('020-second.md', '<p>Two</p>');
        $this->assertFileExists($first_file);
        $this->assertFileExists($second_file);

        Dj_App_Hooks::addFilter('app.plugin.faq.compare', [$this, 'filterCompareReversed']);

        try {
            $contents = $this->getContents($faq_obj);
        } finally {
            $is_removed = Dj_App_Hooks::removeFilter('app.plugin.faq.compare', [$this, 'filterCompareReversed']);
        }

        $this->assertTrue($is_removed, 'the compare listener came off');
        $this->assertSame([ '<p>Two</p>', '<p>One</p>', ], $contents);
    }

    public function filterSortValueFileReversed($val, $ctx = [])
    {
        if ($ctx['field'] == 'file') {
            $val = strrev($val);
        }

        return $val;
    }

    /**
     * Pins that a site's filter decides the value an answer is sorted by: the file names read
     * backwards put the second answer first.
     */
    public function testGetSortValueLetsAFilterChangeWhatIsCompared()
    {
        $faq_obj = new Djebel_Faq_Plugin();
        $first_file = $this->writeFaq('010-first.md', '<p>One</p>');
        $second_file = $this->writeFaq('020-second.md', '<p>Two</p>');
        $this->assertFileExists($first_file);
        $this->assertFileExists($second_file);

        Dj_App_Hooks::addFilter('app.plugin.faq.sort_value', [$this, 'filterSortValueFileReversed']);

        try {
            $contents = $this->getContents($faq_obj);
        } finally {
            $is_removed = Dj_App_Hooks::removeFilter('app.plugin.faq.sort_value', [$this, 'filterSortValueFileReversed']);
        }

        $this->assertTrue($is_removed, 'the sort value listener came off');
        $this->assertSame([ '<p>Two</p>', '<p>One</p>', ], $contents);
    }

    public function filterHashFromTitle($hash_id, $ctx = [])
    {
        $hash_id = 'id-' . $ctx['meta']['title'];

        return $hash_id;
    }

    /**
     * Pins that a site's filter gives an answer the id its page links to.
     */
    public function testGetHashLetsAFilterSetTheId()
    {
        $faq_obj = new Djebel_Faq_Plugin();
        $faq_file = $this->writeFaq('010-first.md', '<p>One</p>');
        $this->assertFileExists($faq_file);

        Dj_App_Hooks::addFilter('app.plugin.faq.hash', [$this, 'filterHashFromTitle']);

        try {
            $faq_data = $faq_obj->getFaqData();
        } finally {
            $is_removed = Dj_App_Hooks::removeFilter('app.plugin.faq.hash', [$this, 'filterHashFromTitle']);
        }

        $ids = array_column($faq_data, 'id');

        $this->assertTrue($is_removed, 'the hash listener came off');
        $this->assertSame([ 'id-010-first.md', ], $ids);
    }

    public function filterItemDropSecondRetitleFirst($item, $ctx = [])
    {
        $this->last_ctx = $ctx;
        $file_name = basename($ctx['file']);

        if ($file_name == '020-second.md') {
            $item = [];
        } else {
            $item['title'] = 'Changed';
        }

        return $item;
    }

    /**
     * Pins that a site's filter can change an answer as its file gave it, or leave it out.
     */
    public function testLoadFaqFromMarkdownLetsAFilterChangeOrDropAnAnswer()
    {
        $faq_obj = new Djebel_Faq_Plugin();
        $first_file = $this->writeFaq('010-first.md', '<p>One</p>');
        $second_file = $this->writeFaq('020-second.md', '<p>Two</p>');
        $this->assertFileExists($first_file);
        $this->assertFileExists($second_file);

        Dj_App_Hooks::addFilter('app.plugin.faq.item', [$this, 'filterItemDropSecondRetitleFirst']);

        try {
            $faq_data = $faq_obj->getFaqData();
        } finally {
            $is_removed = Dj_App_Hooks::removeFilter('app.plugin.faq.item', [$this, 'filterItemDropSecondRetitleFirst']);
        }

        $titles = array_column($faq_data, 'title');
        $contents = array_column($faq_data, 'content');

        $this->assertTrue($is_removed, 'the item listener came off');
        $this->assertSame([ 'Changed', ], $titles);
        $this->assertSame([ '<p>One</p>', ], $contents);
        $this->assertSame('md', $this->last_ctx['ext']);
    }

    public function filterCollectionIdOtherSet($collection_id)
    {
        $collection_id = '../Other Set';

        return $collection_id;
    }

    /**
     * Pins that a site's filter picks the collection, made a slug so it stays one folder name
     * inside the collections.
     */
    public function testGetCurrentCollectionIdLetsAFilterPickTheCollection()
    {
        $faq_obj = new Djebel_Faq_Plugin();
        $default_file = $this->writeFaq('010-first.md', '<p>One</p>');
        $this->assertFileExists($default_file);

        $data_params = [ 'plugin' => 'djebel-faq', ];
        $other_file = Dj_App_Util::getContentDataDir($data_params) . '/other-set/030-third.md';
        $write_res_obj = Dj_App_File_Util::write($other_file, '<p>Three</p>');
        $this->assertTrue($write_res_obj->isSuccess(), "the other collection's answer was not written: {$write_res_obj->msg}");

        Dj_App_Hooks::addFilter('app.plugin.faq.collection_id', [$this, 'filterCollectionIdOtherSet']);

        try {
            $contents = $this->getContents($faq_obj);
        } finally {
            $is_removed = Dj_App_Hooks::removeFilter('app.plugin.faq.collection_id', [$this, 'filterCollectionIdOtherSet']);
        }

        $this->assertTrue($is_removed, 'the collection id listener came off');
        $this->assertSame([ '<p>Three</p>', ], $contents);
    }

    public function filterDataDirElsewhere($data_dir, $ctx = [])
    {
        $this->last_ctx = $ctx;
        $data_dir = $this->test_dir . '/elsewhere';

        return $data_dir;
    }

    /**
     * Pins that a site's filter can keep a collection's answers in a folder of its own.
     */
    public function testGetDataDirectoryLetsAFilterMoveTheFolder()
    {
        $faq_obj = new Djebel_Faq_Plugin();
        $default_file = $this->writeFaq('010-first.md', '<p>One</p>');
        $this->assertFileExists($default_file);

        $elsewhere_file = $this->test_dir . '/elsewhere/030-third.md';
        $write_res_obj = Dj_App_File_Util::write($elsewhere_file, '<p>Three</p>');
        $this->assertTrue($write_res_obj->isSuccess(), "the moved answer was not written: {$write_res_obj->msg}");

        Dj_App_Hooks::addFilter('app.plugin.faq.data_dir', [$this, 'filterDataDirElsewhere']);

        try {
            $contents = $this->getContents($faq_obj);
        } finally {
            $is_removed = Dj_App_Hooks::removeFilter('app.plugin.faq.data_dir', [$this, 'filterDataDirElsewhere']);
        }

        $this->assertTrue($is_removed, 'the data dir listener came off');
        $this->assertSame([ '<p>Three</p>', ], $contents);
        $this->assertSame('default', $this->last_ctx['collection_id']);
    }

    public function filterCacheParamsOff($cache_params, $ctx = [])
    {
        $this->last_ctx = $ctx;
        $cache_params['enabled'] = 0;

        return $cache_params;
    }

    /**
     * Pins that a site's filter can switch the cache off for a collection: every call then reads
     * the files again.
     */
    public function testGetFaqDataLetsAFilterChangeHowTheListIsCached()
    {
        $faq_obj = new Djebel_Faq_Plugin();
        $faq_file = $this->writeFaq('010-first.md', '<p>One</p>');
        $this->assertFileExists($faq_file);

        Dj_App_Hooks::addFilter('app.plugin.faq.cache_params', [$this, 'filterCacheParamsOff']);

        try {
            $first_contents = $this->getContents($faq_obj);
            $second_contents = $this->getContents($faq_obj);
        } finally {
            $is_removed = Dj_App_Hooks::removeFilter('app.plugin.faq.cache_params', [$this, 'filterCacheParamsOff']);
        }

        $this->assertTrue($is_removed, 'the cache params listener came off');
        $this->assertSame([ '<p>One</p>', ], $first_contents);
        $this->assertSame($first_contents, $second_contents);
        $this->assertSame(2, $this->files_read, 'the files are read on every call');
        $this->assertSame('default', $this->last_ctx['collection_id']);
    }

    public function filterParamsWithTitle($params)
    {
        $params['title'] = 'Help & support';

        return $params;
    }

    /**
     * Pins that a site's filter can set the shortcode's params, and that a title it sets is
     * escaped like one written on the page.
     */
    public function testRenderFaqTakesItsParamsFromTheFilter()
    {
        $faq_obj = new Djebel_Faq_Plugin();
        $faq_file = $this->writeFaq('010-first.md', '<p>One</p>');
        $this->assertFileExists($faq_file);

        Dj_App_Hooks::addFilter('app.plugin.faq.params', [$this, 'filterParamsWithTitle']);
        ob_start();

        try {
            $render_res = $faq_obj->renderFaq();
        } finally {
            $faq_html = ob_get_clean();
            $is_removed = Dj_App_Hooks::removeFilter('app.plugin.faq.params', [$this, 'filterParamsWithTitle']);
        }

        $this->assertTrue($is_removed, 'the params listener came off');
        $this->assertNull($render_res, 'the answers were printed');
        $this->assertStringContainsString('<h2 class="djebel-plugin-faq-title">Help &amp; support</h2>', $faq_html);
    }

    public function renderListStartMarker($ctx = [])
    {
        $this->last_ctx = $ctx;
        echo '<!-- list start -->';
    }

    public function renderListEndMarker($ctx = [])
    {
        echo '<!-- list end -->';
    }

    /**
     * Pins that a site's listeners print inside the list, one before the answers and one after.
     */
    public function testRenderFaqFiresTheListActionsAroundTheAnswers()
    {
        $faq_obj = new Djebel_Faq_Plugin();
        $faq_file = $this->writeFaq('010-first.md', '<p>One</p>');
        $this->assertFileExists($faq_file);

        Dj_App_Hooks::addAction('app.plugin.faq.list_start', [$this, 'renderListStartMarker']);
        Dj_App_Hooks::addAction('app.plugin.faq.list_end', [$this, 'renderListEndMarker']);
        ob_start();

        try {
            $render_res = $faq_obj->renderFaq();
        } finally {
            $faq_html = ob_get_clean();
            $is_start_removed = Dj_App_Hooks::removeAction('app.plugin.faq.list_start', [$this, 'renderListStartMarker']);
            $is_end_removed = Dj_App_Hooks::removeAction('app.plugin.faq.list_end', [$this, 'renderListEndMarker']);
        }

        $list_pos = strpos($faq_html, 'class="djebel-plugin-faq-list"');
        $start_pos = strpos($faq_html, '<!-- list start -->');
        $item_pos = strpos($faq_html, 'class="djebel-plugin-faq-item"');
        $end_pos = strpos($faq_html, '<!-- list end -->');

        $this->assertTrue($is_start_removed, 'the list start listener came off');
        $this->assertTrue($is_end_removed, 'the list end listener came off');
        $this->assertNull($render_res, 'the answers were printed');
        $this->assertIsInt($start_pos, 'the list start marker is printed');
        $this->assertIsInt($end_pos, 'the list end marker is printed');
        $this->assertGreaterThan($list_pos, $start_pos);
        $this->assertGreaterThan($start_pos, $item_pos);
        $this->assertGreaterThan($item_pos, $end_pos);
        $this->assertCount(1, $this->last_ctx['faq_data']);
    }

    public function filterPrintAssetsOff($print_assets, $ctx = [])
    {
        $this->last_ctx = $ctx;
        $print_assets = 'off';

        return $print_assets;
    }

    /**
     * Pins that a site's filter is asked, with the shortcode's params, before this plugin prints
     * its CSS and JS, and that its off word keeps them out.
     */
    public function testRenderAssetsLeavesTheAssetsOutWhenAFilterSaysOff()
    {
        $faq_obj = new Djebel_Faq_Plugin();
        $assets_ctx = [ 'params' => [ 'id' => 'billing', ], ];

        Dj_App_Hooks::addFilter('app.plugin.faq.print_assets', [$this, 'filterPrintAssetsOff']);
        ob_start();

        try {
            $is_printed = $faq_obj->renderAssets($assets_ctx);
        } finally {
            $assets_html = ob_get_clean();
            $is_removed = Dj_App_Hooks::removeFilter('app.plugin.faq.print_assets', [$this, 'filterPrintAssetsOff']);
        }

        $this->assertTrue($is_removed, 'the print assets listener came off');
        $this->assertFalse($is_printed);
        $this->assertSame('', $assets_html);
        $this->assertSame($assets_ctx, $this->last_ctx);
    }

    /**
     * Loads the HTML lib of the site this plugin sits in. The plugin can be inside the site's private
     * dir or outside it, so the folders above are tried one by one.
     */
    private function loadHtmlLib()
    {
        $dir = dirname(__DIR__);
        $parent_dir = dirname($dir);
        $lib_dir = $dir . '/.ht_djebel/app/lib';

        while ($parent_dir != $dir && !is_dir($lib_dir . '/' . Djebel_Faq_Plugin::HTML_LIB_ID)) {
            $dir = $parent_dir;
            $parent_dir = dirname($dir);
            $lib_dir = $dir . '/.ht_djebel/app/lib';
        }

        $lib_params = [ 'dir' => $lib_dir, ];
        $lib_res_obj = Dj_App_Lib::loadLib(Djebel_Faq_Plugin::HTML_LIB_ID, $lib_params);
        $this->assertTrue($lib_res_obj->loaded, "the site's private dir has no HTML lib");
    }

    private function writeFaq($name, $content)
    {
        $data_params = [ 'plugin' => 'djebel-faq', ];
        $file = Dj_App_Util::getContentDataDir($data_params) . '/default/' . $name;
        $write_res_obj = Dj_App_File_Util::write($file, $content);

        $this->assertTrue($write_res_obj->isSuccess(), "{$name} was not written: {$write_res_obj->msg}");

        return $file;
    }

    private function getContents($faq_obj)
    {
        $faq_data = $faq_obj->getFaqData();
        $contents = array_column($faq_data, 'content');

        return $contents;
    }
}
