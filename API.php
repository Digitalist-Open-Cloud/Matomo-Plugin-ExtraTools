<?php

/**
 * ExtraTools
 *
 * @link https://github.com/digitalist-se/extratools
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\ExtraTools;

use Piwik\Piwik;

/**
 * API for plugin ExtraTools
 *
 * @method static \Piwik\Plugins\ExtraTools\API getInstance()
 */
class API extends \Piwik\Plugin\API
{
    public function getPhpInfo()
    {
        // It shows environment variables and cookies, which can hold passwords.
        Piwik::checkUserHasSuperUserAccess();

        ob_start();
        phpinfo();
        $phpinfo = ob_get_contents();
        ob_end_clean();
        $phpinfo = preg_replace('%^.*<body>(.*)</body>.*$%ms', '$1', $phpinfo);
        return "
    <style type='text/css'>
        #phpinfo pre {margin: 0; font-family: monospace;}
        #phpinfo table {border-collapse: collapse; border: 0; width: 100%; table-layout: fixed; margin: 8px 0 24px;}
        #phpinfo td, #phpinfo th {border: 0; border-bottom: 1px solid #eee; font-size: 13px; vertical-align: baseline;
            padding: 8px; overflow-wrap: anywhere;}
        #phpinfo h1 {font-size: 18px; margin: 32px 0 8px;}
        #phpinfo h2 {font-size: 18px; margin: 32px 0 8px;}
        #phpinfo .h h1 {margin: 0;}
        #phpinfo .e {width: 30%; font-weight: 500;}
        #phpinfo .h, #phpinfo th {background-color: #f7f7f7; font-weight: 500; text-align: left;}
        #phpinfo .v {font-family: monospace; font-size: 12px;}
        #phpinfo .v i {color: #666;}
        #phpinfo img, #phpinfo hr {display: none;}
    </style>
    <div id='phpinfo'>
        $phpinfo
    </div>
    ";
    }
}
