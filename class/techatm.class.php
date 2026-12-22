<?php

namespace ATM\scrumboard;

/**
 * Class TechATM
 * Helper class used for the module's technical update calls.
 */
class TechATM
{
	/**
	 * @var \DoliDB Database handler (result of a new DoliDB)
	 */
	public $db;

	/**
	 * @var string Error string
	 * @see $errors
	 */
	public $error;

	/**
	 * @var string[] Array of error strings
	 */
	public $errors = [];

	/**
	 * @var int|null Never assigned: the code is in $TResponseHeader['reponse_code'].
	 */
	public $reponse_code;

	/**
	 * @var string[]|null Synthetic status line of the last call (`HTTP/1.1 <code>`), no other header
	 */
	public $http_response_header;

	/**
	 * @var array self::$http_response_header parsed by self::parseHeaders()
	 */
	public $TResponseHeader;

	/**
	 * @var string|object|false Last fetched payload (raw body, decoded JSON, or false on failure)
	 */
	public $data = false;

	/**
	 * URL of the domain handling the technical calls.
	 */
	const ATM_TECH_URL = 'https://tech.atm-consulting.fr';

	/**
	 * Version of this class. Bumped when the calling contract changes so the
	 * server can return a different payload (e.g. JSON instead of plain HTML).
	 */
	const CALL_VERSION = 1.0;

	/**
	 * Constructor.
	 *
	 * @param \DoliDB $db Database handler
	 */
	public function __construct(\DoliDB $db)
	{
		$this->db = $db;
	}

	/**
	 * Build the module about page, from the cache or the ATM technical server,
	 * with a static ATM fallback block when the server is unreachable.
	 *
	 * @param \DolibarrModules $moduleDescriptor Module descriptor
	 * @param bool            $useCache         Read from / write to the 24h cache
	 * @return string                           The about page HTML
	 */
	public function getAboutPage(\DolibarrModules $moduleDescriptor, bool $useCache = true): string
	{
		global $langs;

		$url = self::ATM_TECH_URL . '/modules/modules-page-about.php';
		$url .= '?module=' . $moduleDescriptor->name;
		$url .= '&id=' . $moduleDescriptor->numero;
		$url .= '&version=' . $moduleDescriptor->version;
		$url .= '&langs=' . $langs->defaultlang;
		$url .= '&callv=' . self::CALL_VERSION;

		$cachePath = DOL_DATA_ROOT . "/modules-atm/temp/about_page";
		$cacheFileName = dol_sanitizeFileName($moduleDescriptor->name . '_' . $langs->defaultlang) . '.html';
		$cacheFilePath = $cachePath . '/' . $cacheFileName;

		if ($useCache && is_readable($cacheFilePath)) {
			$lastChange = filemtime($cacheFilePath);
			if ($lastChange > time() - 86400) {
				$content = file_get_contents($cacheFilePath);
				if ($content !== false) {
					return $content;
				}
			}
		}

		$content = $this->getContents($url);
		$fromServer = ($content !== false && $content !== '');

		if (!$fromServer) {
			// About page goes here
			$content = '';
			$content .= '<div style="float: left;"><img src="../img/Dolibarr_Preferred_Partner_logo.png" /></div>';
			$content .= '<div>' . $langs->trans('ATMAbout') . '</div>';
			$content .= '<hr/><center>';
			$content .= '<a href="http://www.atm-consulting.fr" target="_blank"><img src="../img/ATM_logo.jpg" /></a>';
			$content .= '</center>';
		}

		// Never cache the fallback.
		if ($useCache && $fromServer) {
			if (!is_dir($cachePath)) {
				$res = dol_mkdir($cachePath, DOL_DATA_ROOT);
			} else {
				$res = true;
			}

			if ($res) {
				$comment = '<!-- Generated from ' . $url . ' -->' . "\r\n";

				file_put_contents(
					$cacheFilePath,
					$comment . $content
				);
			}
		}

		return $content;
	}

	/**
	 * Build the URL exposing the module's last available version.
	 *
	 * @param \DolibarrModules $moduleDescriptor Module descriptor
	 * @return string                           The last-version URL
	 */
	public static function getLastModuleVersionUrl(\DolibarrModules $moduleDescriptor): string
	{
		$url = self::ATM_TECH_URL . '/modules/modules-last-version.php';
		$url .= '?module=' . $moduleDescriptor->name;
		$url .= '&number=' . $moduleDescriptor->numero;
		$url .= '&version=' . $moduleDescriptor->version;
		$url .= '&dolversion=' . DOL_VERSION;
		$url .= '&callv=' . self::CALL_VERSION;
		return $url;
	}

	/**
	 * Fetch a URL and decode its JSON payload, tolerating a leading non-JSON prefix.
	 *
	 * No return type: the PHP floor is 7.1.
	 *
	 * @param string $url URL to fetch
	 * @return object|array|scalar|null|false The decoded JSON, or false on failure
	 */
	public function getJsonData(string $url)
	{
		$responseHeaders = [];
		$res = $this->fetchUrl($url, $responseHeaders);
		$this->http_response_header = $responseHeaders;
		$this->TResponseHeader = self::parseHeaders($responseHeaders);

		$this->data = false;
		if ($res !== false) {
			$pos = strpos($res, '{');
			if ($pos > 0) {
				// A leading prefix means the output is not clean; trim to the JSON start.
				$res = substr($res, $pos);
			}

			$this->data = json_decode($res);
		}

		return $this->data;
	}

	/**
	 * Fetch a URL's raw contents.
	 *
	 * No return type: the PHP floor is 7.1.
	 *
	 * @param string $url URL to fetch
	 * @return string|false The body, or false on failure
	 */
	public function getContents(string $url)
	{
		$responseHeaders = [];
		$res = $this->fetchUrl($url, $responseHeaders);
		$this->http_response_header = $responseHeaders;
		$this->TResponseHeader = self::parseHeaders($responseHeaders);

		$this->data = ($res !== false) ? $res : false;
		return $this->data;
	}

	/**
	 * Read a URL through the Dolibarr HTTP helper.
	 *
	 * Timeouts come from MAIN_USE_CONNECT_TIMEOUT / MAIN_USE_RESPONSE_TIMEOUT: never pass them as
	 * arguments, Dolibarr < 22 drops them silently. $ssl_verifypeer stays 1, not -1 (auto).
	 * No return type: the PHP floor is 7.1.
	 *
	 * @param string        $url             URL to fetch
	 * @param string[]|null $responseHeaders Set to the synthetic status line `HTTP/1.1 <code>`
	 * @return string|false                  The body of a 200, or false otherwise
	 */
	private function fetchUrl(string $url, ?array &$responseHeaders = null)
	{
		require_once DOL_DOCUMENT_ROOT.'/core/lib/geturl.lib.php';

		$res = getURLContent(
			$url,
			'GET',
			'',
			1,
			array(),
			array('http', 'https'),
			0,
			1
		);

		$responseHeaders = array();
		if (!empty($res['http_code'])) {
			$responseHeaders[] = 'HTTP/1.1 '.$res['http_code'];
		}

		if (empty($res['content']) || (int) $res['http_code'] !== 200) {
			return false;
		}

		return $res['content'];
	}

	// phpcs:disable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps -- name shared by every TechATM copy of the ATM range.
	/**
	 * Map an HTTP status code to its reason phrase.
	 *
	 * @param int|null $code HTTP status code
	 * @return string        The reason phrase
	 */
	public static function http_response_code_msg(?int $code = null): string
	{
		if ($code === null) {
			return 'Unknown http status code NULL';
		}

		switch ($code) {
			case 100:
				$text = 'Continue';
				break;
			case 101:
				$text = 'Switching Protocols';
				break;
			case 200:
				$text = 'OK';
				break;
			case 201:
				$text = 'Created';
				break;
			case 202:
				$text = 'Accepted';
				break;
			case 203:
				$text = 'Non-Authoritative Information';
				break;
			case 204:
				$text = 'No Content';
				break;
			case 205:
				$text = 'Reset Content';
				break;
			case 206:
				$text = 'Partial Content';
				break;
			case 300:
				$text = 'Multiple Choices';
				break;
			case 301:
				$text = 'Moved Permanently';
				break;
			case 302:
				$text = 'Moved Temporarily';
				break;
			case 303:
				$text = 'See Other';
				break;
			case 304:
				$text = 'Not Modified';
				break;
			case 305:
				$text = 'Use Proxy';
				break;
			case 400:
				$text = 'Bad Request';
				break;
			case 401:
				$text = 'Unauthorized';
				break;
			case 402:
				$text = 'Payment Required';
				break;
			case 403:
				$text = 'Forbidden';
				break;
			case 404:
				$text = 'Not Found';
				break;
			case 405:
				$text = 'Method Not Allowed';
				break;
			case 406:
				$text = 'Not Acceptable';
				break;
			case 407:
				$text = 'Proxy Authentication Required';
				break;
			case 408:
				$text = 'Request Time-out';
				break;
			case 409:
				$text = 'Conflict';
				break;
			case 410:
				$text = 'Gone';
				break;
			case 411:
				$text = 'Length Required';
				break;
			case 412:
				$text = 'Precondition Failed';
				break;
			case 413:
				$text = 'Request Entity Too Large';
				break;
			case 414:
				$text = 'Request-URI Too Large';
				break;
			case 415:
				$text = 'Unsupported Media Type';
				break;
			case 500:
				$text = 'Internal Server Error';
				break;
			case 501:
				$text = 'Not Implemented';
				break;
			case 502:
				$text = 'Bad Gateway';
				break;
			case 503:
				$text = 'Service Unavailable';
				break;
			case 504:
				$text = 'Gateway Time-out';
				break;
			case 505:
				$text = 'HTTP Version not supported';
				break;
			default:
				$text = 'Unknown http status code "' . dol_htmlentities((string) $code) . '"';
				break;
		}

		return $text;
	}
	// phpcs:enable PEAR.NamingConventions.ValidFunctionName.ScopeNotCamelCaps

	/**
	 * Parse header lines into an associative array, the status code under 'reponse_code'.
	 *
	 * @param string[]|mixed $headers Header lines; anything else yields []
	 * @return array                  Parsed headers, 'reponse_code' included when present
	 */
	public static function parseHeaders($headers): array
	{
		$head = [];
		if (!is_array($headers)) {
			return $head;
		}

		foreach ($headers as $k => $v) {
			$t = explode(':', $v, 2);
			if (isset($t[1])) {
				$head[trim($t[0])] = trim($t[1]);
			} else {
				$head[] = $v;
				if (preg_match("#HTTP/[0-9\.]+\s+([0-9]+)#", $v, $out)) {
					$head['reponse_code'] = intval($out[1]);
				}
			}
		}
		return $head;
	}
}
