<?php
namespace AppZz\Http\RT\Vendors;
use AppZz\Http\RT\Tracker;
use AppZz\Helpers\Arr;
use DiDom\Document;

class Thread extends Tracker {

	public function __construct ($config)
	{
		parent::__construct ($config);
	}

    public function sync ()
    {
        $themes = $this->_db->from('thread')
            ->where('status', 1)
            ->fetchAll();

        foreach ($themes as $theme) {
            $data = $this->_get_content($theme['url']);

            if ( ! empty ($data->url)) {
                //if (strcmp($theme['magnet'], $data->url) !== 0 OR strcmp($theme['title'], $data->title) !== 0) {
                if (strcmp($theme['hash'], $data->hash) !== 0) {

                    $update = [
                        'magnet'      => $data->url,
                        'title'       => $data->title,
                        'last_update' => date ('Y-m-d H:i:s'),
                        'hash'        => $data->hash
                    ];

                    $this->_update ($theme['id'], $update);
                    $this->_add_torrent($data->url, $theme['name']);
                }
            }
        }
    }

	private function _update ($id, array $data = [])
	{
		if (empty($data)) {
			return FALSE;
		}

		return $this->_db->update('thread')
					->set($data)
					->where('id', $id)
					->limit(1)
					->execute();
	}

    private function _get_content ($url)
    {
        $ret = new \stdClass;
        $status = NULL;
        $response = $this->_request ($url, [], $status);

        if ($status === 200) {
            $html = HtmlDomParser::str_get_html ($response);
            $title = $html->find('title', 0);

            if ($title) {
                $ret->title = $title[0]->text();
                $encoding = mb_detect_encoding ($ret->title, ['utf-8', 'cp1251']);
                $ret->title = mb_convert_encoding ($ret->title, 'utf-8', $encoding);
            }

            $urls = $html->find('a');

            foreach ($urls as $u) {
                $href = $u->getAttribute('href');
                if ( ! empty ($href) AND preg_match('#magnet\:#', $href)) {
                    $ret->url = $href;

                    if (preg_match('#.*btih\:(\w{40}).*#iu', $ret->url, $pr)) {
                        $ret->hash = strtolower($pr[1]);
                    }

                    break;
                }
            }

            return $ret;
        }

        return FALSE;
    }
}
