<?php
namespace AppZz\Http\RT;
use AppZz\Helpers\Arr;
use AppZz\Http\CurlClient;
use AppZz\Http\TransmissionRPC;
use AppZz\Http\TelegramMessage;
use Envms\FluentPDO\Query AS FPDO;
use DateTimeZone;

class Tracker {

	protected $_db;
    protected $_proxy;
    protected $_telegram;
    protected $_location;
    protected $_transmission;

	public function __construct ($config = [])
	{
        $this->_load_config ($config);
	}

    public function __destruct ()
    {
        if ($this->_db) {
            $this->_db->close();
        }
    }

	public static function leprod ($config) : Vendors\LEProd
	{
		return new Vendors\LEProd ($config);
	}

	public static function thread ($config) : Vendors\Thread
	{
		return new Vendors\Thread ($config);
	}

    public function send_tg_message ($title, $message) : void
    {
        $tg = TelegramMessage::factory ();
        $tg->token(Arr::get($this->_telegram, 'token'));
        $tg->chat_id(Arr::get($this->_telegram, 'chat_id'));
        $tg->markdown();

        if ( ! empty ($this->_proxy)) {
            $tg->proxy($this->_proxy);
        }

        $tg->theme_id(Arr::get($this->_telegram, 'theme'));
        $tg->text($message);
        $tg->title($title);
        $tg->silent(true);
        $tg->send();
    }

    protected function _load_config ($config = []) : void
    {
        if ( ! empty ($config)) {

            foreach ($config as $group => $value) {
                switch ($group):

                    case 'locations':
                        $this->_location = Arr::get ($value, 'tv');
                    break;

                    case 'transmission':
                        $this->_transmission = $value;
                    break;

                    case 'database':
                        $dsn = sprintf ('mysql:unix_socket=%s;dbname=%s', Arr::get ($value, 'socket'), Arr::get ($value, 'dbname'));
                        $this->_db = $this->_connect ($dsn, Arr::get ($value, 'dbuser'), Arr::get ($value, 'dbpassword'));
                    break;

                    case 'proxy':
                        $this->_proxy = $value;
                    break;

                    case 'telegram':
                        $this->_telegram = $value;
                    break;

                endswitch;
            }

            if (empty ($this->_location)
                or ! ($this->_db instanceof \Envms\FluentPDO\Query)) {
                throw new Exception ('Config no loaded');
            }

        }
    }

    protected function _connect (string $dsn, string $username, string $password) : \Envms\FluentPDO\Query
    {
        $pdo = new \PDO ($dsn, $username, $password);
        return new FPDO ($pdo);
    }

	protected function _request (string $url = '', array $options = [], &$status = NULL)
	{
        $json       = Arr::get ($options, 'json');
        $use_proxy  = Arr::get ($options, 'proxy', TRUE);
        $params     = Arr::get ($options, 'params', []);
        $method     = Arr::get ($options, 'method', 'GET');
        $cookiefile = Arr::get ($options, 'cookiefile');
        $ajax       = Arr::get ($options, 'ajax');
        $referer    = Arr::get ($options, 'referer');
        $accept     = Arr::get ($options, 'accept');

        if (empty ($accept)) {
            $accept = $json ? 'json' : '*/*';
        }

        $headers = $options = [];

        if ( ! empty ($cookiefile)) {
            $options = [
                'CURLOPT_COOKIEFILE' => $cookiefile,
                'CURLOPT_COOKIEJAR'  => $cookiefile,
            ];
        }

		$request = CurlClient::request($url, $method, $params, $headers, $options)
					->browser('chrome', 'mac')
					->accept($accept, 'gzip');

        if ($ajax) {
            $request->ajax();
        }

        if ($referer) {
            $request->referer($referer);
        }

		if ( ! empty ($this->_proxy)) {
			$proxy_host               = Arr::get ($this->_proxy, 'host');
			$proxy_params             = [];
			$proxy_params['port']     = Arr::get ($this->_proxy, 'port', 1080);
			$proxy_params['type']     = Arr::get ($this->_proxy, 'type', 'http');
			$proxy_params['username'] = Arr::get ($this->_proxy, 'username');
			$proxy_params['password'] = Arr::get ($this->_proxy, 'password');
			$request->proxy($proxy_host, $proxy_params);
		}

		$response = $request->send();
        $status = $response->get_status();

        return $response->get_body();
	}

    protected function _get_theme ($value = 0)
    {
        $result = $this->_db->from('theme');

        if (is_numeric($value)) {
            $result->where('id', $value);
        } else {
            $value = rtrim ($value, '/');
            $result->where('url', $value);
        }

        $result->limit (1);

        return $result->fetch();
    }

    protected function _add_torrent ($url, $name)
    {
        $location = $this->_location . trim (DIRECTORY_SEPARATOR . $name);
        $tr = new TransmissionRPC (Arr::get($this->_transmission, 'host'));
        $tr->auth(Arr::get($this->_transmission, 'username'), Arr::get($this->_transmission, 'password'));
        return $tr->add_file ($url, $location);
    }
}
