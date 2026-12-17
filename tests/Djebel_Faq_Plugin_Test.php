<?php

use PHPUnit\Framework\TestCase;

class Djebel_Faq_Plugin_Test extends TestCase
{
    private $test_dir = '';
    private $original_options = [];
    private $files_read = 0;

    protected function setUp(): void
    {
        $dir_params = [ 'prefix' => 'djebel_faq_test', 'ext' => '', ];
        $this->test_dir = Dj_App_File_Util::generateTempFile($dir_params);

        $options_obj = Dj_App_Options::getInstance();
        $this->original_options = $options_obj->getAll();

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
