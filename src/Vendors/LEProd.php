<?php
namespace AppZz\Http\RT\Vendors;
use AppZz\Http\RT\Tracker;
use AppZz\Helpers\Arr;
use DiDom\Document;
use AppZz\Http\CurlClient;

class LEProd extends Tracker {

	public function __construct ($config)
	{
		parent::__construct ($config);
	}

    public function sync ()
    {
        $themes = $this->_db->from('leprod')
            ->where('status', 1)
            ->fetchAll();

        foreach ($themes as $theme) {
            $data = $this->_get_content($theme['url']);

            if ( ! empty ($data->url)) {
                if (strcmp($theme['hash'], $data->hash) !== 0 or $theme['tr_id'] === 0) {

                    $tor_data = (array)$this->_add_torrent($data->url, $data->name);

                    $update = [
                        'magnet'      => $data->url,
                        'title'       => $data->title,
                        'last_update' => date ('Y-m-d H:i:s'),
                        'hash'        => $data->hash,
                        'tr_id'       => (int)Arr::get($tor_data, 'id', 0)
                    ];

                    if (empty ($theme['name'])) {
                        $update['name'] = $data->name;
                    }

                    $this->_update ($theme['id'], $update);
                    $this->toggle($theme['id']);
                }
            }
        }
    }

    public function toggle (?int $id = 0)
    {
        $results = $this->_db->from('leprod')
            ->where('tr_updated', 0)
            ->where('episode IS NOT ?', NULL);

        if ( ! empty ($id)) {
            $results->where('id', $id);
        }

        $results = $results->where('tr_id > ?', 0)
            ->fetchAll('id', 'tr_id, episode');

        if ( ! empty ($results)) {
            foreach ($results as $r) {
                $updated = $this->_toggle_torrent ($r['tr_id'], (string)$r['episode']);
                if ($updated) {
                    $this->_update ($r['id'], ['tr_updated'=>1]);
                }
            }
        }
    }

	private function _update ($id, array $data = [])
	{
		if (empty($data)) {
			return FALSE;
		}

		return $this->_db->update('leprod')
					->set($data)
					->where('id', $id)
					->limit(1)
					->execute();
	}

    private function _get_content ($url)
    {
        $ret = new \stdClass;
        $response = $this->_request ($url, [], $status);

        if ($status === 200) {
            $html = new Document ($response);
            $title = $html->find('h1');

            if ($title) {
                $ret->title = $title[0]->text();
                $tit_parts = explode ('/', $ret->title);
                if (preg_match ('#(.*)\s\[.*#', array_pop($tit_parts), $pr)) {
                    $ret->name = trim ($pr[1]);
                } else {
                    $ret->name = preg_replace ('#[^\w\s\-\,\!\.]+#iu', '', $ret->title);
                }
            }

            $urls = $html->find('.buttons .button-2 a');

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
