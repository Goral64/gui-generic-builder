<?php
header("Access-Control-Allow-Origin: *");
$result = "";
if(isset($_SERVER["QUERY_STRING"])) {
    switch($_SERVER["QUERY_STRING"]) {
        case "l":
            $result .= '<a href="https://buycoffee.to/gui-generic-and-builder" target="_blank" title = "Postaw nam kawę na buycoffee.to"><img src="img/postaw_kawe.svg" style="width: 150px" alt="Postaw nam kawę na buycoffee.to"></a>';
            $result .= '<br><a href="https://paypal.me/GUIGenericIBuilder" target="_blank" title = "Postaw nam kawę poprzez wpłatę PayPal"><img src="img/paypal_btn.svg" style="width: 150px" alt="Postaw nam kawę poprzez wpłatę PayPal"></a>';
            break;
        case "r":
            $result .= '<a href="https://forum.supla.org/viewforum.php?f=88" target="_blank" title = "Odwiedź forum użytkowników SUPLA"><img src="img/forum_btn.svg" style="width: 150px" alt="Odwiedź forum użytkowników SUPLA"></a>';
            $result .= '<br><img src="img/empty_btn.svg" style="width: 150px" alt="">';
            //$result .= '<br><a href="https://gui-generic-builder.supla.io/grav" target="_blank" title = "Zapoznaj się z instrukcją GUI Generic"><img src="img/ggb_btn.svg" style="width: 150px" alt="Zapoznaj się z instrukcją GUI Generic"></a>';
            break;
        case "tl": // ???
            break;
        case "tr": // ??
            break;
    }
}
?>
<html>
<head>
    <style>
        body {
            background: #00d151;
            color: #fff;
            max-width: 160px;
            max-height: 90px;
            width: 160px;
            height: 90px;
            overflow: hidden;
            padding: 0;
            margin: 0;
        }

        .center {
            display: flex;
            justify-content: center;
            align-items: center;
            height: 90px;
        }
    </style>
</head>
<body>
<div class="center">
    <p><?php

        echo $result;
        ?></p>
</div>
</body>
</html>