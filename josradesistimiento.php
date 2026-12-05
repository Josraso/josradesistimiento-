<?php
/**
 * Módulo: josradesistimiento
 * Botón de desistimiento — Directiva (UE) 2023/2673 y Directiva 2011/83/UE.
 * Compatible PrestaShop 1.7, 8.x y 9.x.
 *
 * El historial de cambios está en CHANGELOG.md.
 *
 * @author josra
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/classes/JosradesistimientoUpdater.php';

class Josradesistimiento extends Module
{
    const ESTADO_CONFIG_KEY = 'JOSRA_DESIST_ID_ESTADO';

    /** Estados de solicitud en los que ya no hay nada que gestionar */
    const ESTADOS_CERRADOS = ['rechazado', 'completado', 'cancelado', 'expirado'];

    /** Estados de solicitud que no "consumen" unidades del pedido */
    const ESTADOS_ANULADOS = ['rechazado', 'cancelado', 'expirado'];

    public function __construct()
    {
        $this->name          = 'josradesistimiento';
        $this->tab           = 'front_office_features';
        $this->version       = '1.6.0';
        $this->author        = 'josra';
        $this->need_instance = 0;
        $this->bootstrap     = true;

        parent::__construct();

        $this->displayName = $this->l('Botón de Desistimiento UE 2023/2673');
        $this->description = $this->l(
            'Implementa el botón de desistimiento obligatorio según la Directiva (UE) 2023/2673. ' .
            'Flujo en dos pasos, desistimiento por productos, fotos, acuse de recibo y gestión de solicitudes.'
        );
        $this->ps_versions_compliancy = ['min' => '1.7.0.0', 'max' => _PS_VERSION_];
    }

    /**
     * PrestaShop devuelve las traducciones de módulo ya escapadas para HTML
     * (htmlspecialchars). Aquí se devuelven como texto plano y cada salida se
     * escapa una sola vez donde se pinta: así no salen &quot; en correos, PDF,
     * mensajes ni plantillas.
     */
    public function l($string, $specific = false, $locale = null)
    {
        return html_entity_decode((string) parent::l($string, $specific, $locale), ENT_QUOTES, 'UTF-8');
    }

    public function getUpdater()
    {
        return new JosradesistimientoUpdater($this);
    }

    /* =========================================================
     *  INSTALACIÓN / DESINSTALACIÓN
     * ========================================================= */

    public function install()
    {
        return parent::install()
            && $this->installSql()
            && $this->installOrderState()
            && $this->installConfiguration()
            && $this->registerHooks()
            && $this->getUpdater()->registerHooks();
    }

    public function uninstall()
    {
        $this->getUpdater()->notifyUninstall();

        Configuration::deleteByName('JOSRADESISTIMIENTO_UPD_TS');
        Configuration::deleteByName('JOSRADESISTIMIENTO_UPD_INFO');
        Configuration::deleteByName('JOSRADESISTIMIENTO_UPD_SU');
        Configuration::deleteByName('JOSRADESISTIMIENTO_UPD_LT');

        // El estado de pedido NO se borra para no perder historial
        return parent::uninstall()
            && $this->uninstallSql()
            && $this->uninstallConfiguration();
    }

    /**
     * Crea (o completa) todas las tablas del módulo. Se llama también desde el
     * upgrade y al abrir la configuración, para que la tienda se repare sola
     * si el módulo se ha subido por FTP sin pasar por la actualización.
     */
    public function installSql()
    {
        $db = Db::getInstance();
        $engine = _MYSQL_ENGINE_;

        $ok = $db->execute('
            CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'josra_desistimiento` (
                `id_desistimiento`     INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_order`             INT(11) UNSIGNED NOT NULL DEFAULT 0,
                `id_customer`          INT(11) UNSIGNED NOT NULL DEFAULT 0,
                `reference`            VARCHAR(64)  NOT NULL DEFAULT \'\',
                `nombre`               VARCHAR(150) NOT NULL DEFAULT \'\',
                `email`                VARCHAR(255) NOT NULL DEFAULT \'\',
                `motivo`               VARCHAR(20)  NOT NULL DEFAULT \'\',
                `comentario`           TEXT,
                `estado`               VARCHAR(20)  NOT NULL DEFAULT \'pendiente\',
                `opcion_retencion`     VARCHAR(20)  NOT NULL DEFAULT \'\',
                `ip`                   VARCHAR(45)  NOT NULL DEFAULT \'\',
                `fecha_solicitud`      DATETIME     NOT NULL,
                `fecha_procesado`      DATETIME     NULL,
                `fecha_limite`         DATETIME     NULL,
                `motivo_rechazo`       TEXT,
                `notas_internas`       TEXT,
                `bienes_recibidos`     TINYINT(1)   NOT NULL DEFAULT 0,
                `reembolsado`          TINYINT(1)   NOT NULL DEFAULT 0,
                `recordatorio_enviado` TINYINT(1)   NOT NULL DEFAULT 0,
                `fecha_aprobado`       DATETIME     NULL,
                `fecha_rechazado`      DATETIME     NULL,
                `fecha_recibido`       DATETIME     NULL,
                `fecha_reembolsado`    DATETIME     NULL,
                `fecha_cancelado`      DATETIME     NULL,
                `auditoria`            TEXT,
                `token`                VARCHAR(64)  NOT NULL DEFAULT \'\',
                PRIMARY KEY (`id_desistimiento`),
                KEY `idx_reference` (`reference`),
                KEY `idx_order`     (`id_order`),
                KEY `idx_customer`  (`id_customer`),
                KEY `idx_estado`    (`estado`)
            ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8mb4
        ');

        $ok = $db->execute('
            CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'josra_desistimiento_exclusion` (
                `id_exclusion`    INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                `tipo`            VARCHAR(20) NOT NULL DEFAULT \'producto\',
                `id_objeto`       INT(11) UNSIGNED NOT NULL DEFAULT 0,
                `modo`            VARCHAR(20) NOT NULL DEFAULT \'excluir\',
                `dias_ampliados`  INT(11) NULL,
                `date_add`        DATETIME NOT NULL,
                PRIMARY KEY (`id_exclusion`),
                KEY `idx_tipo_objeto` (`tipo`, `id_objeto`)
            ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8mb4
        ') && $ok;

        // Productos (y unidades) incluidos en cada solicitud
        $ok = $db->execute('
            CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'josra_desistimiento_linea` (
                `id_linea`             INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_desistimiento`     INT(11) UNSIGNED NOT NULL,
                `id_order_detail`      INT(11) UNSIGNED NOT NULL DEFAULT 0,
                `id_product`           INT(11) UNSIGNED NOT NULL DEFAULT 0,
                `id_product_attribute` INT(11) UNSIGNED NOT NULL DEFAULT 0,
                `nombre_producto`      VARCHAR(255) NOT NULL DEFAULT \'\',
                `referencia_producto`  VARCHAR(64)  NOT NULL DEFAULT \'\',
                `cantidad`             INT(11) UNSIGNED NOT NULL DEFAULT 1,
                `precio_unitario`      DECIMAL(20,6) NOT NULL DEFAULT 0,
                PRIMARY KEY (`id_linea`),
                KEY `idx_desistimiento` (`id_desistimiento`),
                KEY `idx_order_detail`  (`id_order_detail`)
            ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8mb4
        ') && $ok;

        // Fotos que adjunta el cliente (se guardan fuera de la web, en la carpeta upload)
        $ok = $db->execute('
            CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'josra_desistimiento_adjunto` (
                `id_adjunto`       INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_desistimiento` INT(11) UNSIGNED NOT NULL,
                `fichero`          VARCHAR(255) NOT NULL,
                `nombre_original`  VARCHAR(255) NOT NULL DEFAULT \'\',
                `mime`             VARCHAR(100) NOT NULL DEFAULT \'\',
                `tamano`           INT(11) UNSIGNED NOT NULL DEFAULT 0,
                `date_add`         DATETIME NOT NULL,
                PRIMARY KEY (`id_adjunto`),
                KEY `idx_desistimiento` (`id_desistimiento`)
            ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8mb4
        ') && $ok;

        // Fecha real de entrega indicada a mano por el comercio
        $ok = $db->execute('
            CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'josra_desistimiento_entrega` (
                `id_order`      INT(11) UNSIGNED NOT NULL,
                `fecha_entrega` DATETIME NOT NULL,
                `empleado`      VARCHAR(255) NOT NULL DEFAULT \'\',
                `date_upd`      DATETIME NOT NULL,
                PRIMARY KEY (`id_order`)
            ) ENGINE=' . $engine . ' DEFAULT CHARSET=utf8mb4
        ') && $ok;

        // Instalaciones antiguas: columnas que faltan en la tabla principal
        $ok = $this->asegurarColumnas() && $ok;

        $this->prepararCarpetaAdjuntos();

        return $ok;
    }

    private function asegurarColumnas()
    {
        $tabla = _DB_PREFIX_ . 'josra_desistimiento';
        $existentes = [];
        $procesadoNulo = true;
        $rows = Db::getInstance()->executeS('SHOW COLUMNS FROM `' . $tabla . '`');
        if (!$rows) {
            return false;
        }
        foreach ($rows as $row) {
            $existentes[] = $row['Field'];
            if ($row['Field'] === 'fecha_procesado' && strtoupper($row['Null']) !== 'YES') {
                $procesadoNulo = false;
            }
        }

        $columnas = [
            'fecha_limite'         => 'ADD `fecha_limite` DATETIME NULL',
            'motivo_rechazo'       => 'ADD `motivo_rechazo` TEXT',
            'notas_internas'       => 'ADD `notas_internas` TEXT',
            'bienes_recibidos'     => 'ADD `bienes_recibidos` TINYINT(1) NOT NULL DEFAULT 0',
            'reembolsado'          => 'ADD `reembolsado` TINYINT(1) NOT NULL DEFAULT 0',
            'recordatorio_enviado' => 'ADD `recordatorio_enviado` TINYINT(1) NOT NULL DEFAULT 0',
            'fecha_aprobado'       => 'ADD `fecha_aprobado` DATETIME NULL',
            'fecha_rechazado'      => 'ADD `fecha_rechazado` DATETIME NULL',
            'fecha_recibido'       => 'ADD `fecha_recibido` DATETIME NULL',
            'fecha_reembolsado'    => 'ADD `fecha_reembolsado` DATETIME NULL',
            'fecha_cancelado'      => 'ADD `fecha_cancelado` DATETIME NULL',
            'auditoria'            => 'ADD `auditoria` TEXT',
            'token'                => 'ADD `token` VARCHAR(64) NOT NULL DEFAULT \'\'',
        ];

        $ok = true;
        foreach ($columnas as $nombre => $clausula) {
            if (!in_array($nombre, $existentes, true)) {
                $ok = Db::getInstance()->execute('ALTER TABLE `' . $tabla . '` ' . $clausula) && $ok;
            }
        }

        // fecha_procesado era NOT NULL implícito en algunas instalaciones antiguas
        if (!$procesadoNulo) {
            Db::getInstance()->execute('ALTER TABLE `' . $tabla . '` MODIFY `fecha_procesado` DATETIME NULL');
        }

        return $ok;
    }

    private function uninstallSql()
    {
        $ok = true;
        foreach (['josra_desistimiento', 'josra_desistimiento_exclusion', 'josra_desistimiento_linea',
            'josra_desistimiento_adjunto', 'josra_desistimiento_entrega'] as $tabla) {
            $ok = Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . $tabla . '`') && $ok;
        }

        // Las fotos subidas por los clientes se borran con el módulo
        $dir = $this->getCarpetaAdjuntos();
        if (is_dir($dir)) {
            Tools::deleteDirectory($dir, true);
        }

        return $ok;
    }

    /**
     * Crea el estado de pedido "En desistimiento" si no existe.
     */
    public function installOrderState()
    {
        $idExistente = (int) Configuration::get(self::ESTADO_CONFIG_KEY);
        if ($idExistente > 0) {
            $os = new OrderState($idExistente);
            if (Validate::isLoadedObject($os) && !$os->deleted) {
                return true;
            }
        }

        $os = new OrderState();
        $os->color        = '#FF8C00';
        $os->unremovable  = false;
        $os->hidden       = false;
        $os->send_email   = false;
        $os->delivery     = false;
        $os->logable      = true;
        $os->invoice      = false;
        $os->module_name  = $this->name;

        foreach (Language::getLanguages(false) as $lang) {
            $os->name[$lang['id_lang']] = 'En desistimiento';
        }

        if (!$os->add()) {
            return false;
        }

        Configuration::updateValue(self::ESTADO_CONFIG_KEY, (int) $os->id);

        $iconSrc = _PS_MODULE_DIR_ . $this->name . '/views/img/estado_desistimiento.gif';
        $iconDst = _PS_IMG_DIR_ . 'os/' . (int) $os->id . '.gif';
        if (file_exists($iconSrc)) {
            @copy($iconSrc, $iconDst);
        }

        return true;
    }

    /**
     * Valores por defecto. Solo escribe las claves que no existen, para poder
     * llamarlo también desde el upgrade sin pisar la configuración del comercio.
     */
    public function installConfiguration()
    {
        $defaults = [
            'JOSRA_DESIST_FOOTER'                  => 1,
            'JOSRA_DESIST_PRODUCT'                 => 1,
            'JOSRA_DESIST_ACCOUNT'                 => 1,
            'JOSRA_DESIST_EMAIL'                   => 1,
            'JOSRA_DESIST_DIAS'                    => 14,
            'JOSRA_DESIST_RETENCION'               => 1,
            'JOSRA_DESIST_BONO_PORCENT'            => 10,
            'JOSRA_DESIST_EMAIL_COPIA'             => '',
            'JOSRA_DESIST_TEXTO_BOTON'             => 'Desistir del contrato aquí',
            'JOSRA_DESIST_COLOR_BOTON'             => '#e74c3c',
            'JOSRA_DESIST_GASTOS_DEVOLUCION'       => 'cliente',
            'JOSRA_DESIST_DIRECCION_DEVOLUCION'    => '',
            'JOSRA_DESIST_POLITICA_URL'            => '',
            'JOSRA_DESIST_EMAIL_REMITENTE'         => '',
            'JOSRA_DESIST_EMAIL_REPLYTO'           => '',
            'JOSRA_DESIST_MOTIVO_OTRO_OBLIGATORIO' => 0,
            'JOSRA_DESIST_CARRIERS_EXCLUIDOS'      => '',
            'JOSRA_DESIST_ESTADOS_EXCLUIDOS'       => '',
            'JOSRA_DESIST_GRUPOS_B2B_EXCLUIDOS'    => '',
            'JOSRA_DESIST_EXCLUIR_SI_EMPRESA'      => 0,
            'JOSRA_DESIST_CRON_TOKEN'              => Tools::passwdGen(32),
            // v1.4.0
            'JOSRA_DESIST_ADJUNTOS'                => 1,
            'JOSRA_DESIST_ADJUNTOS_MAX'            => 5,
            'JOSRA_DESIST_ADJUNTOS_MB'             => 5,
            'JOSRA_DESIST_SLA_REEMBOLSO'           => 14,
            'JOSRA_DESIST_EMAIL_DECISION'          => 1,
            'JOSRA_DESIST_ESTADOS_REEMBOLSO'       => (string) (int) Configuration::get('PS_OS_REFUND'),
            'JOSRA_DESIST_CRON_LOG'                => '',
            // v1.5.0
            'JOSRA_DESIST_BLOQUE_POSICION'         => (Configuration::hasKey('JOSRA_DESIST_PRODUCT') && !Configuration::get('JOSRA_DESIST_PRODUCT')) ? 'none' : 'additional',
            'JOSRA_DESIST_POLITICA_CMS'            => 0,
            'JOSRA_DESIST_ESTADOS_ENTREGADO'       => (string) (int) Configuration::get('PS_OS_DELIVERED'),
            'JOSRA_DESIST_ANTES_ENTREGA'           => 1,
            'JOSRA_DESIST_EMAIL_PEDIDO'            => 1,
            // v1.6.0
            'JOSRA_DESIST_FOOTER_POSICION'         => (Configuration::hasKey('JOSRA_DESIST_FOOTER') && !Configuration::get('JOSRA_DESIST_FOOTER')) ? 'none' : 'after',
            'JOSRA_DESIST_AVISO_CHECKOUT'          => 1,
        ];

        foreach ($defaults as $key => $value) {
            if (!Configuration::hasKey($key)) {
                Configuration::updateValue($key, $value);
            }
        }
        if (!Configuration::get('JOSRA_DESIST_CRON_TOKEN')) {
            Configuration::updateValue('JOSRA_DESIST_CRON_TOKEN', Tools::passwdGen(32));
        }

        foreach (Language::getLanguages(false) as $lang) {
            $idLang = (int) $lang['id_lang'];
            if (!Configuration::hasKey('JOSRA_DESIST_POLITICA_TEXTO_' . $idLang)) {
                Configuration::updateValue('JOSRA_DESIST_POLITICA_TEXTO_' . $idLang, '', true);
            }
            if (!Configuration::hasKey('JOSRA_DESIST_BLOQUE_TEXTO_' . $idLang)) {
                Configuration::updateValue('JOSRA_DESIST_BLOQUE_TEXTO_' . $idLang, $this->getTextoBloquePorDefecto(), true);
            }
            if (!Configuration::hasKey('JOSRA_DESIST_MOTIVO_OTRO_LABEL_' . $idLang)) {
                Configuration::updateValue('JOSRA_DESIST_MOTIVO_OTRO_LABEL_' . $idLang, $this->l('Otro motivo'), true);
            }
            if (!Configuration::hasKey('JOSRA_DESIST_MOTIVOS_' . $idLang)) {
                Configuration::updateValue(
                    'JOSRA_DESIST_MOTIVOS_' . $idLang,
                    $this->serializarMotivos($this->getMotivosPorDefecto()),
                    true
                );
            }
        }

        return true;
    }

    private function uninstallConfiguration()
    {
        foreach ([
            'JOSRA_DESIST_FOOTER', 'JOSRA_DESIST_PRODUCT', 'JOSRA_DESIST_ACCOUNT',
            'JOSRA_DESIST_EMAIL', 'JOSRA_DESIST_DIAS', 'JOSRA_DESIST_RETENCION',
            'JOSRA_DESIST_BONO_PORCENT', 'JOSRA_DESIST_EMAIL_COPIA',
            'JOSRA_DESIST_TEXTO_BOTON', 'JOSRA_DESIST_COLOR_BOTON',
            'JOSRA_DESIST_GASTOS_DEVOLUCION', 'JOSRA_DESIST_DIRECCION_DEVOLUCION',
            'JOSRA_DESIST_POLITICA_URL', 'JOSRA_DESIST_EMAIL_REMITENTE',
            'JOSRA_DESIST_EMAIL_REPLYTO', 'JOSRA_DESIST_MOTIVO_OTRO_OBLIGATORIO',
            'JOSRA_DESIST_CARRIERS_EXCLUIDOS', 'JOSRA_DESIST_ESTADOS_EXCLUIDOS',
            'JOSRA_DESIST_GRUPOS_B2B_EXCLUIDOS', 'JOSRA_DESIST_EXCLUIR_SI_EMPRESA',
            'JOSRA_DESIST_CRON_TOKEN', 'JOSRA_DESIST_ADJUNTOS', 'JOSRA_DESIST_ADJUNTOS_MAX',
            'JOSRA_DESIST_ADJUNTOS_MB', 'JOSRA_DESIST_SLA_REEMBOLSO', 'JOSRA_DESIST_EMAIL_DECISION',
            'JOSRA_DESIST_ESTADOS_REEMBOLSO', 'JOSRA_DESIST_CRON_LOG', 'JOSRA_DESIST_BLOQUE_POSICION',
            'JOSRA_DESIST_POLITICA_CMS', 'JOSRA_DESIST_ESTADOS_ENTREGADO', 'JOSRA_DESIST_ANTES_ENTREGA',
            'JOSRA_DESIST_EMAIL_PEDIDO', 'JOSRA_DESIST_FOOTER_POSICION', 'JOSRA_DESIST_AVISO_CHECKOUT',
            self::ESTADO_CONFIG_KEY,
        ] as $key) {
            Configuration::deleteByName($key);
        }
        foreach (Language::getLanguages(false) as $lang) {
            $idLang = (int) $lang['id_lang'];
            Configuration::deleteByName('JOSRA_DESIST_POLITICA_TEXTO_' . $idLang);
            Configuration::deleteByName('JOSRA_DESIST_MOTIVOS_' . $idLang);
            Configuration::deleteByName('JOSRA_DESIST_MOTIVO_OTRO_LABEL_' . $idLang);
            Configuration::deleteByName('JOSRA_DESIST_BLOQUE_TEXTO_' . $idLang);
        }

        return true;
    }

    public function getHooksModulo()
    {
        return [
            'displayFooter',
            'displayProductAdditionalInfo',
            'displayCustomerAccount',
            'displayOrderDetail',
            'displayHeader',
            'displayAdminOrderMainBottom',   // PS 1.7.7+ / 8 / 9
            'displayAdminOrder',             // PS 1.7 < 1.7.7
            'actionOrderStatusPostUpdate',   // cierre automático al reembolsar el pedido
            'displayReassurance',            // bloque informativo en la ficha de producto
            'displayFooterProduct',
            'displayProductExtraContent',    // pestaña propia en la ficha de producto
            'actionEmailAddAfterContent',    // información de desistimiento en el correo del pedido
            'displayFooterBefore',           // posiciones del botón del pie
            'displayFooterAfter',
            'displayPaymentTop',             // aviso de portes de devolución en el checkout
        ];
    }

    public function registerHooks()
    {
        foreach ($this->getHooksModulo() as $hook) {
            if (!$this->isRegisteredInHook($hook)) {
                $this->registerHook($hook);
            }
        }

        return true;
    }

    /* =========================================================
     *  ACTUALIZADOR
     * ========================================================= */

    /** Aviso periódico al servidor de actualizaciones (solo en el back-office) */
    public function hookActionAdminControllerSetMedia($params)
    {
        $this->getUpdater()->maybePing();
    }

    /** PS 8.1+: la versión nueva aparece en Gestor de módulos > Actualizaciones */
    public function hookActionListModules($params)
    {
        return $this->getUpdater()->getNativeModuleList();
    }

    /* =========================================================
     *  URL DEL BACK-OFFICE
     * ========================================================= */

    /**
     * URL completa de la configuración del módulo. En PS 8/9 la configuración se
     * abre por ruta Symfony y una dirección relativa acaba en 404.
     */
    public function getAdminUrl(array $params = [], $conToken = true)
    {
        $adminDir = defined('_PS_ADMIN_DIR_') ? basename(_PS_ADMIN_DIR_) : '';
        $url = Tools::getShopDomainSsl(true) . __PS_BASE_URI__ . ($adminDir !== '' ? $adminDir . '/' : '')
            . 'index.php?controller=AdminModules&configure=' . $this->name;
        if ($conToken) {
            $url .= '&token=' . Tools::getAdminTokenLite('AdminModules');
        }
        foreach ($params as $k => $v) {
            $url .= '&' . urlencode($k) . '=' . urlencode((string) $v);
        }

        return $url;
    }

    /* =========================================================
     *  CONFIGURACIÓN BACKOFFICE
     * ========================================================= */

    public function getContent()
    {
        $updater = $this->getUpdater();
        $output = $updater->processRequest();

        // Autorreparación: tablas, configuración, hooks y estado de pedido
        $this->installSql();
        $this->installConfiguration();
        $this->registerHooks();
        $this->installOrderState();
        $this->repararTextosGuardados();

        // Descarga de una foto adjunta (sale del script)
        if (Tools::getValue('josra_adjunto')) {
            $this->servirAdjunto((int) Tools::getValue('josra_adjunto'), true);
        }
        // PDF del acuse desde el back-office
        if (Tools::getValue('josra_pdf')) {
            $this->servirPdf((int) Tools::getValue('josra_pdf'));
        }

        if (Tools::isSubmit('josra_guardar_entrega')) {
            $this->postProcessFechaEntrega();
        }
        if (Tools::isSubmit('submit_josra_desistimiento')) {
            $output .= $this->postProcess();
        }
        if (Tools::isSubmit('submit_josra_exclusion_add')) {
            $output .= $this->postProcessExclusionAdd();
        }
        if (Tools::isSubmit('josra_exclusion_delete')) {
            $output .= $this->postProcessExclusionDelete();
        }
        if (Tools::isSubmit('josra_accion')) {
            $output .= $this->postProcessAccionSolicitud();
        }
        if (Tools::isSubmit('submit_josra_regenerar_token')) {
            Configuration::updateValue('JOSRA_DESIST_CRON_TOKEN', Tools::passwdGen(32));
            $output .= $this->displayConfirmation($this->l('Clave de la tarea programada regenerada. Actualiza la URL en tu planificador.'));
        }

        $idVer = (int) Tools::getValue('id_desistimiento');
        if ($idVer && (Tools::isSubmit('viewjosra_desistimiento') || Tools::getValue('josra_ver'))) {
            $detalle = $this->renderDetalleSolicitud($idVer);
            if ($detalle !== '') {
                return $output . $detalle . $updater->renderPanel();
            }
            $output .= $this->displayError($this->l('La solicitud indicada no existe (puede que se haya borrado).'));
        }

        $formularios = $this->renderKpiPanel()
            . $this->renderSolicitudesTable()
            . $this->renderConfigForm()
            . $this->renderExclusionesPanel()
            . $this->renderCronPanel();

        $info = $updater->getInfo();
        $panel = $updater->renderPanel();

        return !empty($info['update_available'])
            ? $output . $panel . $formularios
            : $output . $formularios . $panel;
    }

    private function idsDesdePost($campo)
    {
        return implode(',', array_filter(array_map('intval', (array) Tools::getValue($campo, []))));
    }

    /**
     * Los checkbox de HelperForm llegan como CAMPO_<id>=on, no como array.
     */
    private function idsCheckboxDesdePost($campo, array $idsPosibles)
    {
        $marcados = [];
        foreach ($idsPosibles as $id) {
            if (Tools::getValue($campo . '_' . (int) $id)) {
                $marcados[] = (int) $id;
            }
        }
        // Compatibilidad con envíos como array
        foreach ((array) Tools::getValue($campo, []) as $id) {
            if ((int) $id > 0) {
                $marcados[] = (int) $id;
            }
        }

        return implode(',', array_unique($marcados));
    }

    private function postProcess()
    {
        $errores = [];
        $idLangActual = (int) $this->context->language->id;

        $email = trim((string) Tools::getValue('JOSRA_DESIST_EMAIL_COPIA'));
        foreach (['JOSRA_DESIST_EMAIL_COPIA', 'JOSRA_DESIST_EMAIL_REMITENTE', 'JOSRA_DESIST_EMAIL_REPLYTO'] as $campo) {
            $valor = trim((string) Tools::getValue($campo));
            if ($valor !== '' && !Validate::isEmail($valor)) {
                $errores[] = sprintf($this->l('El email "%s" no es válido; no se ha guardado ese campo.'), $valor);
            }
        }
        $dias = (int) Tools::getValue('JOSRA_DESIST_DIAS');
        if ($dias < 14) {
            $errores[] = $this->l('El plazo de desistimiento no puede ser inferior a 14 días (art. 9 Directiva 2011/83/UE). Se ha guardado 14.');
            $dias = 14;
        }

        $carrierIds = array_map(function ($c) {
            return (int) $c['id_carrier'];
        }, Carrier::getCarriers($idLangActual, true, false, false, null, Carrier::ALL_CARRIERS));
        $estadoIds = array_map(function ($s) {
            return (int) $s['id_order_state'];
        }, OrderState::getOrderStates($idLangActual));
        $grupoIds = array_map(function ($g) {
            return (int) $g['id_group'];
        }, Group::getGroups($idLangActual));

        $fields = [
            'JOSRA_DESIST_BLOQUE_POSICION'         => in_array(Tools::getValue('JOSRA_DESIST_BLOQUE_POSICION'), array_keys($this->getPosicionesBloque()), true)
                ? Tools::getValue('JOSRA_DESIST_BLOQUE_POSICION') : 'none',
            'JOSRA_DESIST_POLITICA_CMS'            => (int) Tools::getValue('JOSRA_DESIST_POLITICA_CMS'),
            'JOSRA_DESIST_ESTADOS_ENTREGADO'       => $this->idsCheckboxDesdePost('JOSRA_DESIST_ESTADOS_ENTREGADO', $estadoIds),
            'JOSRA_DESIST_ANTES_ENTREGA'           => (int) Tools::getValue('JOSRA_DESIST_ANTES_ENTREGA'),
            'JOSRA_DESIST_EMAIL_PEDIDO'            => (int) Tools::getValue('JOSRA_DESIST_EMAIL_PEDIDO'),
            'JOSRA_DESIST_FOOTER_POSICION'         => in_array(Tools::getValue('JOSRA_DESIST_FOOTER_POSICION'), ['none', 'before', 'footer', 'after'], true)
                ? Tools::getValue('JOSRA_DESIST_FOOTER_POSICION') : 'after',
            'JOSRA_DESIST_AVISO_CHECKOUT'          => (int) Tools::getValue('JOSRA_DESIST_AVISO_CHECKOUT'),
            'JOSRA_DESIST_ACCOUNT'                 => (int) Tools::getValue('JOSRA_DESIST_ACCOUNT'),
            'JOSRA_DESIST_EMAIL'                   => (int) Tools::getValue('JOSRA_DESIST_EMAIL'),
            'JOSRA_DESIST_DIAS'                    => $dias,
            'JOSRA_DESIST_RETENCION'               => (int) Tools::getValue('JOSRA_DESIST_RETENCION'),
            'JOSRA_DESIST_BONO_PORCENT'            => max(0, (int) Tools::getValue('JOSRA_DESIST_BONO_PORCENT')),
            'JOSRA_DESIST_TEXTO_BOTON'             => trim(strip_tags((string) Tools::getValue('JOSRA_DESIST_TEXTO_BOTON'))) ?: 'Desistir del contrato aquí',
            'JOSRA_DESIST_COLOR_BOTON'             => preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) Tools::getValue('JOSRA_DESIST_COLOR_BOTON')) ? Tools::getValue('JOSRA_DESIST_COLOR_BOTON') : '#e74c3c',
            'JOSRA_DESIST_GASTOS_DEVOLUCION'       => in_array(Tools::getValue('JOSRA_DESIST_GASTOS_DEVOLUCION'), ['cliente', 'comercio'], true)
                ? Tools::getValue('JOSRA_DESIST_GASTOS_DEVOLUCION') : 'cliente',
            'JOSRA_DESIST_DIRECCION_DEVOLUCION'    => $this->limpiarTexto(Tools::getValue('JOSRA_DESIST_DIRECCION_DEVOLUCION')),
            'JOSRA_DESIST_POLITICA_URL'            => Validate::isAbsoluteUrl((string) Tools::getValue('JOSRA_DESIST_POLITICA_URL')) ? (string) Tools::getValue('JOSRA_DESIST_POLITICA_URL') : '',
            'JOSRA_DESIST_MOTIVO_OTRO_OBLIGATORIO' => (int) Tools::getValue('JOSRA_DESIST_MOTIVO_OTRO_OBLIGATORIO'),
            'JOSRA_DESIST_CARRIERS_EXCLUIDOS'      => $this->idsCheckboxDesdePost('JOSRA_DESIST_CARRIERS_EXCLUIDOS', $carrierIds),
            'JOSRA_DESIST_ESTADOS_EXCLUIDOS'       => $this->idsCheckboxDesdePost('JOSRA_DESIST_ESTADOS_EXCLUIDOS', $estadoIds),
            'JOSRA_DESIST_GRUPOS_B2B_EXCLUIDOS'    => $this->idsCheckboxDesdePost('JOSRA_DESIST_GRUPOS_B2B_EXCLUIDOS', $grupoIds),
            'JOSRA_DESIST_EXCLUIR_SI_EMPRESA'      => (int) Tools::getValue('JOSRA_DESIST_EXCLUIR_SI_EMPRESA'),
            'JOSRA_DESIST_ADJUNTOS'                => (int) Tools::getValue('JOSRA_DESIST_ADJUNTOS'),
            'JOSRA_DESIST_ADJUNTOS_MAX'            => min(10, max(1, (int) Tools::getValue('JOSRA_DESIST_ADJUNTOS_MAX'))),
            'JOSRA_DESIST_ADJUNTOS_MB'             => min(20, max(1, (int) Tools::getValue('JOSRA_DESIST_ADJUNTOS_MB'))),
            'JOSRA_DESIST_SLA_REEMBOLSO'           => max(1, (int) Tools::getValue('JOSRA_DESIST_SLA_REEMBOLSO')),
            'JOSRA_DESIST_EMAIL_DECISION'          => (int) Tools::getValue('JOSRA_DESIST_EMAIL_DECISION'),
            'JOSRA_DESIST_ESTADOS_REEMBOLSO'       => $this->idsCheckboxDesdePost('JOSRA_DESIST_ESTADOS_REEMBOLSO', $estadoIds),
        ];
        foreach (['JOSRA_DESIST_EMAIL_COPIA', 'JOSRA_DESIST_EMAIL_REMITENTE', 'JOSRA_DESIST_EMAIL_REPLYTO'] as $campo) {
            $valor = trim((string) Tools::getValue($campo));
            if ($valor === '' || Validate::isEmail($valor)) {
                $fields[$campo] = $valor;
            }
        }
        unset($email);

        foreach ($fields as $key => $value) {
            Configuration::updateValue($key, $value, true);
        }

        foreach (Language::getLanguages(false) as $lang) {
            $idLang = (int) $lang['id_lang'];
            Configuration::updateValue(
                'JOSRA_DESIST_POLITICA_TEXTO_' . $idLang,
                $this->limpiarTexto(Tools::getValue('JOSRA_DESIST_POLITICA_TEXTO_' . $idLang)),
                true
            );
            $lineas = $this->parsearMotivosTextarea(Tools::getValue('JOSRA_DESIST_MOTIVOS_' . $idLang, ''));
            unset($lineas['otro']);
            if (empty($lineas)) {
                $lineas = $this->getMotivosPorDefecto();
            }
            Configuration::updateValue('JOSRA_DESIST_MOTIVOS_' . $idLang, $this->serializarMotivos($lineas), true);
            Configuration::updateValue(
                'JOSRA_DESIST_MOTIVO_OTRO_LABEL_' . $idLang,
                trim(strip_tags((string) Tools::getValue('JOSRA_DESIST_MOTIVO_OTRO_LABEL_' . $idLang))) ?: $this->l('Otro motivo'),
                true
            );
            Configuration::updateValue(
                'JOSRA_DESIST_BLOQUE_TEXTO_' . $idLang,
                $this->limpiarTexto(Tools::getValue('JOSRA_DESIST_BLOQUE_TEXTO_' . $idLang)),
                true
            );
        }
        if (!$this->idsConfig('JOSRA_DESIST_ESTADOS_ENTREGADO')) {
            $errores[] = $this->l('No has marcado ningún estado de "entregado": el plazo de desistimiento no empezará a contar nunca y los clientes podrán desistir sin límite. Marca al menos uno en "Plazos y reembolso".');
        }

        $html = '';
        foreach ($errores as $error) {
            $html .= $this->displayWarning($error);
        }

        return $html . $this->displayConfirmation($this->l('Configuración guardada correctamente.'));
    }

    /** Texto plano de un textarea: sin HTML y con saltos de línea normales */
    private function limpiarTexto($texto)
    {
        return trim(str_replace(["\r\n", "\r"], "\n", strip_tags((string) $texto)));
    }

    /**
     * Repara los textos guardados por versiones anteriores, que se escapaban dos
     * veces y acumulaban barras y "\r\n" literales en cada guardado.
     */
    public function repararTextosGuardados()
    {
        $claves = ['JOSRA_DESIST_DIRECCION_DEVOLUCION', 'JOSRA_DESIST_TEXTO_BOTON'];
        foreach (Language::getLanguages(false) as $lang) {
            foreach (['JOSRA_DESIST_POLITICA_TEXTO_', 'JOSRA_DESIST_BLOQUE_TEXTO_', 'JOSRA_DESIST_MOTIVO_OTRO_LABEL_', 'JOSRA_DESIST_MOTIVOS_'] as $prefijo) {
                $claves[] = $prefijo . (int) $lang['id_lang'];
            }
        }
        foreach ($claves as $clave) {
            $valor = (string) Configuration::get($clave);
            if (strpos($valor, '\\') === false) {
                continue;
            }
            $limpio = preg_replace('/\\\\+r\\\\+n|\\\\+n|\\\\+r/', "\n", $valor);
            $limpio = preg_replace('/\\\\+([\'"])/', '$1', $limpio);
            $limpio = preg_replace("/\n{3,}/", "\n\n", str_replace('\\', '', $limpio));
            Configuration::updateValue($clave, trim($limpio), true);
        }
    }

    /* =========================================================
     *  MOTIVOS DE DESISTIMIENTO (editables por idioma)
     * ========================================================= */

    public function getMotivosPorDefecto()
    {
        return [
            'arrepentimiento' => $this->l('Me arrepentí de la compra'),
            'talla_color'     => $this->l('Talla / color incorrecto'),
            'no_esperado'     => $this->l('El producto no era lo esperado'),
            'retraso'         => $this->l('Tardó demasiado en llegar'),
            'defecto'         => $this->l('El producto llegó con defecto'),
        ];
    }

    /**
     * Etiqueta de "Otro motivo". Su clave ('otro') es fija para que la opción
     * "exigir detalle" la reconozca siempre.
     */
    public function getMotivoOtroLabel($idLang = null)
    {
        $idLang = $idLang ?: (int) $this->context->language->id;
        $label = Configuration::get('JOSRA_DESIST_MOTIVO_OTRO_LABEL_' . (int) $idLang);

        return $label !== false && $label !== '' ? $label : $this->l('Otro motivo');
    }

    public function getMotivos($idLang = null)
    {
        $idLang = $idLang ?: (int) $this->context->language->id;
        $motivos = $this->deserializarMotivos(Configuration::get('JOSRA_DESIST_MOTIVOS_' . (int) $idLang));
        unset($motivos['otro']);

        if (empty($motivos)) {
            $motivos = $this->getMotivosPorDefecto();
        }
        $motivos['otro'] = $this->getMotivoOtroLabel($idLang);

        return $motivos;
    }

    public function getMotivoLabel($clave, $idLang = null)
    {
        if ((string) $clave === '') {
            return $this->l('No indicado');
        }
        $motivos = $this->getMotivos($idLang);

        return isset($motivos[$clave]) ? $motivos[$clave] : $clave;
    }

    private function parsearMotivosTextarea($texto)
    {
        $motivos = [];
        foreach (preg_split('/\r\n|\r|\n/', (string) $texto) as $linea) {
            $linea = trim($linea);
            if ($linea === '') {
                continue;
            }
            if (strpos($linea, '|') !== false) {
                list($clave, $etiqueta) = array_map('trim', explode('|', $linea, 2));
            } else {
                $clave = $linea;
                $etiqueta = $linea;
            }
            $clave = Tools::substr(Tools::str2url($clave), 0, 20);
            if ($clave === '' || $clave === 'otro') {
                continue;
            }
            $motivos[$clave] = $etiqueta;
        }

        return $motivos;
    }

    public function serializarMotivos(array $motivos)
    {
        $lineas = [];
        foreach ($motivos as $clave => $etiqueta) {
            $lineas[] = $clave . '|' . $etiqueta;
        }

        return implode("\n", $lineas);
    }

    private function deserializarMotivos($raw)
    {
        return empty($raw) ? [] : $this->parsearMotivosTextarea($raw);
    }

    public function idsConfigComoArrayMarcado($configKey)
    {
        $marcados = [];
        foreach ($this->idsConfig($configKey) as $id) {
            $marcados[$configKey . '_' . $id] = 1;
        }

        return $marcados;
    }

    public function idsConfig($configKey)
    {
        return array_values(array_filter(array_map('intval', explode(',', (string) Configuration::get($configKey)))));
    }

    /* =========================================================
     *  ESTADOS DE LA SOLICITUD
     * ========================================================= */

    public function getEstados()
    {
        return [
            'pendiente'  => ['label' => $this->l('Pendiente'),  'clase' => 'warning'],
            'retenido'   => ['label' => $this->l('Retenido (saldo o cambio)'), 'clase' => 'info'],
            'aprobado'   => ['label' => $this->l('Aprobado'),   'clase' => 'info'],
            'completado' => ['label' => $this->l('Reembolsado'), 'clase' => 'success'],
            'procesado'  => ['label' => $this->l('Procesado'),  'clase' => 'success'],
            'rechazado'  => ['label' => $this->l('Rechazado'),  'clase' => 'danger'],
            'cancelado'  => ['label' => $this->l('Cancelado por el cliente'), 'clase' => 'default'],
            'expirado'   => ['label' => $this->l('Expirado'),   'clase' => 'default'],
        ];
    }

    public function getEstadoLabel($estado)
    {
        $estados = $this->getEstados();

        return isset($estados[$estado]) ? $estados[$estado]['label'] : $estado;
    }

    /** Callback de HelperList */
    public function renderEstadoLista($estado, $row)
    {
        $estados = $this->getEstados();
        $clase = isset($estados[$estado]) ? $estados[$estado]['clase'] : 'default';

        return '<span class="label label-' . $clase . '">' . htmlspecialchars($this->getEstadoLabel($estado)) . '</span>';
    }

    /** Callback de HelperList */
    public function renderMotivoLista($motivo, $row)
    {
        return htmlspecialchars($this->getMotivoLabel($motivo));
    }

    /** Callback de HelperList */
    public function renderFechaLista($fecha, $row)
    {
        return $this->formatearFecha($fecha, false);
    }

    /** Callback de HelperList */
    public function renderPlazoLista($fecha, $row)
    {
        if (empty($fecha) || in_array($row['estado'], self::ESTADOS_CERRADOS, true) || !empty($row['reembolsado'])) {
            return '—';
        }
        $restan = (int) floor((strtotime($fecha) - time()) / 86400);
        $texto = $this->formatearFecha($fecha, false);
        if ($restan < 0) {
            return '<span class="label label-danger">' . $texto . ' · ' . $this->l('vencido') . '</span>';
        }
        if ($restan <= 3) {
            return '<span class="label label-warning">' . $texto . ' · ' . sprintf($this->l('%d días'), $restan) . '</span>';
        }

        return $texto;
    }

    public function formatearFecha($fecha, $conHora = true)
    {
        if (empty($fecha) || strpos((string) $fecha, '0000-00-00') === 0) {
            return '—';
        }

        return date($conHora ? 'd/m/Y H:i' : 'd/m/Y', strtotime($fecha));
    }

    /* =========================================================
     *  FORMULARIO DE CONFIGURACIÓN
     * ========================================================= */

    private function renderConfigForm()
    {
        $helper = new HelperForm();
        $helper->show_toolbar  = false;
        $helper->table         = $this->table;
        $helper->module        = $this;
        $helper->default_form_language    = $this->context->language->id;
        $helper->allow_employee_form_lang = Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG', 0);
        $helper->identifier    = $this->identifier;
        $helper->submit_action = 'submit_josra_desistimiento';
        $helper->currentIndex  = $this->getAdminUrl([], false);
        $helper->token = Tools::getAdminTokenLite('AdminModules');

        $motivosPorIdioma = [];
        $politicaPorIdioma = [];
        $motivoOtroPorIdioma = [];
        foreach (Language::getLanguages(false) as $lang) {
            $idLang = (int) $lang['id_lang'];
            $motivosCustom = $this->getMotivos($idLang);
            unset($motivosCustom['otro']);
            $motivosPorIdioma[$idLang]    = $this->serializarMotivos($motivosCustom);
            $politicaPorIdioma[$idLang]   = Configuration::get('JOSRA_DESIST_POLITICA_TEXTO_' . $idLang);
            $motivoOtroPorIdioma[$idLang] = $this->getMotivoOtroLabel($idLang);
        }

        $valores = [];
        foreach ([
            'JOSRA_DESIST_FOOTER_POSICION', 'JOSRA_DESIST_AVISO_CHECKOUT', 'JOSRA_DESIST_BLOQUE_POSICION', 'JOSRA_DESIST_POLITICA_CMS', 'JOSRA_DESIST_ANTES_ENTREGA',
            'JOSRA_DESIST_EMAIL_PEDIDO', 'JOSRA_DESIST_ACCOUNT', 'JOSRA_DESIST_EMAIL',
            'JOSRA_DESIST_DIAS', 'JOSRA_DESIST_RETENCION', 'JOSRA_DESIST_BONO_PORCENT', 'JOSRA_DESIST_EMAIL_COPIA',
            'JOSRA_DESIST_TEXTO_BOTON', 'JOSRA_DESIST_COLOR_BOTON', 'JOSRA_DESIST_GASTOS_DEVOLUCION',
            'JOSRA_DESIST_DIRECCION_DEVOLUCION', 'JOSRA_DESIST_POLITICA_URL', 'JOSRA_DESIST_EMAIL_REMITENTE',
            'JOSRA_DESIST_EMAIL_REPLYTO', 'JOSRA_DESIST_MOTIVO_OTRO_OBLIGATORIO', 'JOSRA_DESIST_EXCLUIR_SI_EMPRESA',
            'JOSRA_DESIST_ADJUNTOS', 'JOSRA_DESIST_ADJUNTOS_MAX', 'JOSRA_DESIST_ADJUNTOS_MB',
            'JOSRA_DESIST_SLA_REEMBOLSO', 'JOSRA_DESIST_EMAIL_DECISION',
        ] as $key) {
            $valores[$key] = Configuration::get($key);
        }
        $valores['JOSRA_DESIST_POLITICA_TEXTO']    = $politicaPorIdioma;
        $valores['JOSRA_DESIST_MOTIVOS']           = $motivosPorIdioma;
        $valores['JOSRA_DESIST_MOTIVO_OTRO_LABEL'] = $motivoOtroPorIdioma;
        $valores['JOSRA_DESIST_BLOQUE_TEXTO'] = [];
        foreach (Language::getLanguages(false) as $lang) {
            $valores['JOSRA_DESIST_BLOQUE_TEXTO'][(int) $lang['id_lang']] = Configuration::get('JOSRA_DESIST_BLOQUE_TEXTO_' . (int) $lang['id_lang']);
        }
        foreach (['JOSRA_DESIST_CARRIERS_EXCLUIDOS', 'JOSRA_DESIST_ESTADOS_EXCLUIDOS',
            'JOSRA_DESIST_GRUPOS_B2B_EXCLUIDOS', 'JOSRA_DESIST_ESTADOS_REEMBOLSO', 'JOSRA_DESIST_ESTADOS_ENTREGADO'] as $key) {
            $valores = array_merge($valores, $this->idsConfigComoArrayMarcado($key));
        }

        $helper->tpl_vars = [
            'fields_value' => $valores,
            'languages'    => $this->context->controller->getLanguages(),
            'id_language'  => $this->context->language->id,
        ];

        $sw = [
            ['id' => 'active_on',  'value' => 1, 'label' => $this->l('Sí')],
            ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')],
        ];

        $idLangActual = (int) $this->context->language->id;

        $carriersQuery = [];
        foreach (Carrier::getCarriers($idLangActual, true, false, false, null, Carrier::ALL_CARRIERS) as $carrier) {
            $carriersQuery[] = ['id' => (int) $carrier['id_carrier'], 'name' => $carrier['name']];
        }
        $orderStatesQuery = [];
        foreach (OrderState::getOrderStates($idLangActual) as $orderState) {
            $orderStatesQuery[] = ['id' => (int) $orderState['id_order_state'], 'name' => $orderState['name']];
        }
        $cmsQuery = [['id' => 0, 'name' => $this->l('— Ninguna (usar la URL de abajo) —')]];
        foreach (CMS::listCms($idLangActual) as $cms) {
            $cmsQuery[] = ['id' => (int) $cms['id_cms'], 'name' => $cms['meta_title']];
        }
        $posicionesQuery = [];
        foreach ($this->getPosicionesBloque() as $id => $nombre) {
            $posicionesQuery[] = ['id' => $id, 'name' => $nombre];
        }

        $groupsQuery = [];
        foreach (Group::getGroups($idLangActual) as $group) {
            $groupsQuery[] = ['id' => (int) $group['id_group'], 'name' => $group['name']];
        }

        return $helper->generateForm([[
            'form' => [
                'legend' => [
                    'title' => $this->l('Configuración'),
                    'icon'  => 'icon-cogs',
                ],
                'tabs' => [
                    'visibilidad' => $this->l('Visibilidad'),
                    'producto'    => $this->l('Ficha de producto'),
                    'legal'       => $this->l('Devoluciones y política'),
                    'motivos'     => $this->l('Motivos'),
                    'fotos'       => $this->l('Fotos'),
                    'plazos'      => $this->l('Plazos y reembolso'),
                    'retencion'   => $this->l('Retención'),
                    'textos'      => $this->l('Textos y diseño'),
                    'notif'       => $this->l('Correos'),
                    'filtros'     => $this->l('Filtros y exenciones'),
                ],
                'input' => [
                    // ---- VISIBILIDAD ----
                    [
                        'type'    => 'select',
                        'label'   => $this->l('Botón en el pie de página'),
                        'name'    => 'JOSRA_DESIST_FOOTER_POSICION',
                        'tab'     => 'visibilidad',
                        'options' => ['query' => [
                            ['id' => 'after',  'name' => $this->l('Debajo de las columnas del pie, a todo el ancho (displayFooterAfter)')],
                            ['id' => 'before', 'name' => $this->l('Encima del pie, a todo el ancho (displayFooterBefore)')],
                            ['id' => 'footer', 'name' => $this->l('Dentro de las columnas del pie (displayFooter)')],
                            ['id' => 'none',   'name' => $this->l('No mostrar')],
                        ], 'id' => 'id', 'name' => 'name'],
                        'desc'    => $this->l('La Directiva pide que el botón esté siempre visible. Si en tu tema queda mal colocado, prueba otra posición.'),
                    ],
                    [
                        'type'   => 'switch',
                        'label'  => $this->l('Aviso de desistimiento y portes junto a la casilla de condiciones del checkout'),
                        'name'   => 'JOSRA_DESIST_AVISO_CHECKOUT',
                        'tab'    => 'visibilidad',
                        'values' => $sw,
                        'desc'   => $this->l('Recuadro corto en el paso de pago, encima de "Acepto las condiciones": plazo, quién paga la devolución y enlace a la política. Así queda informado antes de comprar.'),
                    ],
                    // ---- FICHA DE PRODUCTO ----
                    [
                        'type'    => 'select',
                        'label'   => $this->l('Dónde mostrar el aviso de desistimiento'),
                        'name'    => 'JOSRA_DESIST_BLOQUE_POSICION',
                        'tab'     => 'producto',
                        'options' => ['query' => $posicionesQuery, 'id' => 'id', 'name' => 'name'],
                        'desc'    => $this->l('Recuadro con el plazo, el enlace a la política y el botón "Desistir del contrato aquí". Si el producto está exento o tiene el plazo ampliado, el aviso lo dice. Según el tema, alguna posición puede no existir: prueba otra.'),
                    ],
                    [
                        'type'  => 'textarea',
                        'label' => $this->l('Texto del aviso'),
                        'name'  => 'JOSRA_DESIST_BLOQUE_TEXTO',
                        'tab'   => 'producto',
                        'lang'  => true,
                        'rows'  => 3,
                        'desc'  => $this->l('{dias} se cambia por los días de plazo de ese producto.'),
                    ],

                    [
                        'type'   => 'switch',
                        'label'  => $this->l('Mostrar en Mi cuenta y en el detalle del pedido'),
                        'name'   => 'JOSRA_DESIST_ACCOUNT',
                        'tab'    => 'visibilidad',
                        'values' => $sw,
                        'desc'   => $this->l('Añade también el enlace "Mis desistimientos", donde el cliente ve el estado de sus solicitudes.'),
                    ],
                    // ---- DEVOLUCIONES Y POLÍTICA ----
                    [
                        'type'    => 'select',
                        'label'   => $this->l('Quién paga los gastos de devolución'),
                        'name'    => 'JOSRA_DESIST_GASTOS_DEVOLUCION',
                        'tab'     => 'legal',
                        'options' => [
                            'query' => [
                                ['id' => 'cliente',  'name' => $this->l('El cliente')],
                                ['id' => 'comercio', 'name' => $this->l('La tienda')],
                            ],
                            'id'   => 'id',
                            'name' => 'name',
                        ],
                        'desc' => $this->l('Para que los pague el cliente, tiene que saberlo antes de comprar (art. 6.1.i Directiva 2011/83/UE); si no, los pagas tú. Ponlo en tus condiciones generales; el módulo además lo muestra en el aviso de la ficha de producto, junto a la casilla de condiciones del checkout y en el correo del pedido.'),
                    ],
                    [
                        'type'  => 'textarea',
                        'label' => $this->l('Dirección de devolución'),
                        'name'  => 'JOSRA_DESIST_DIRECCION_DEVOLUCION',
                        'tab'   => 'legal',
                        'rows'  => 4,
                        'desc'  => $this->l('Adónde debe enviar el cliente los productos. Una línea por renglón (nombre, calle, código postal y ciudad, teléfono). Sale en el formulario, en los correos y en el acuse en PDF.'),
                    ],
                    [
                        'type'    => 'select',
                        'label'   => $this->l('Página de tu política de devoluciones'),
                        'name'    => 'JOSRA_DESIST_POLITICA_CMS',
                        'tab'     => 'legal',
                        'options' => ['query' => $cmsQuery, 'id' => 'id', 'name' => 'name'],
                        'desc'    => $this->l('La página CMS donde explicas las devoluciones (por ejemplo "Términos y condiciones" o "Cambios y devoluciones"). Se enlaza desde el aviso de la ficha, el checkout, la página de desistir y el correo del pedido.'),
                    ],
                    [
                        'type'  => 'text',
                        'label' => $this->l('...o enlace a otra dirección'),
                        'name'  => 'JOSRA_DESIST_POLITICA_URL',
                        'tab'   => 'legal',
                        'desc'  => $this->l('Solo si tu política no es una página CMS de esta tienda. Dirección completa, empezando por https://. Si has elegido una página arriba, esto no se usa.'),
                    ],
                    [
                        'type'  => 'textarea',
                        'label' => $this->l('Texto extra en la página de desistir'),
                        'name'  => 'JOSRA_DESIST_POLITICA_TEXTO',
                        'tab'   => 'legal',
                        'lang'  => true,
                        'rows'  => 4,
                        'desc'  => $this->l('Opcional. Se añade al recuadro informativo que hay encima del formulario de desistir, por ejemplo: "Devuelve los productos en su embalaje original y con las etiquetas". No hace falta repetir el plazo ni quién paga la devolución: eso ya sale solo.'),
                    ],
                    // ---- MOTIVOS ----
                    [
                        'type'  => 'textarea',
                        'label' => $this->l('Lista de motivos (uno por línea: clave|Texto)'),
                        'name'  => 'JOSRA_DESIST_MOTIVOS',
                        'tab'   => 'motivos',
                        'lang'  => true,
                        'rows'  => 8,
                        'desc'  => $this->l('Ejemplo: defecto|El producto llegó con defecto. No pongas aquí "Otro motivo": tiene su propio campo justo debajo. Cada idioma tiene su lista.'),
                    ],
                    [
                        'type'  => 'text',
                        'label' => $this->l('Texto de "Otro motivo"'),
                        'name'  => 'JOSRA_DESIST_MOTIVO_OTRO_LABEL',
                        'tab'   => 'motivos',
                        'lang'  => true,
                        'desc'  => $this->l('Siempre es la última opción del desplegable. Solo se puede cambiar el texto.'),
                    ],
                    [
                        'type'   => 'switch',
                        'label'  => $this->l('Pedir detalle si el cliente elige "Otro motivo"'),
                        'name'   => 'JOSRA_DESIST_MOTIVO_OTRO_OBLIGATORIO',
                        'tab'    => 'motivos',
                        'values' => $sw,
                        'desc'   => $this->l('Con "Sí", el comentario pasa a ser obligatorio al elegir "Otro motivo".'),
                    ],
                    // ---- FOTOS ----
                    [
                        'type'   => 'switch',
                        'label'  => $this->l('Permitir que el cliente adjunte fotos'),
                        'name'   => 'JOSRA_DESIST_ADJUNTOS',
                        'tab'    => 'fotos',
                        'values' => $sw,
                        'desc'   => $this->l('Opcional para el cliente: útil si el producto llegó dañado. Se guardan fuera de la parte pública de la web y solo se ven desde aquí.'),
                    ],
                    [
                        'type'   => 'text',
                        'label'  => $this->l('Número máximo de fotos'),
                        'name'   => 'JOSRA_DESIST_ADJUNTOS_MAX',
                        'tab'    => 'fotos',
                        'class'  => 'fixed-width-sm',
                        'desc'   => $this->l('Entre 1 y 10.'),
                    ],
                    [
                        'type'   => 'text',
                        'label'  => $this->l('Tamaño máximo por foto'),
                        'name'   => 'JOSRA_DESIST_ADJUNTOS_MB',
                        'tab'    => 'fotos',
                        'class'  => 'fixed-width-sm',
                        'suffix' => 'MB',
                        'desc'   => sprintf($this->l('Formatos admitidos: JPG, PNG, WEBP y GIF. Tu servidor admite como mucho %s por archivo.'), ini_get('upload_max_filesize')),
                    ],
                    // ---- PLAZOS Y REEMBOLSO ----
                    [
                        'type'   => 'text',
                        'label'  => $this->l('Días para desistir'),
                        'name'   => 'JOSRA_DESIST_DIAS',
                        'tab'    => 'plazos',
                        'class'  => 'fixed-width-sm',
                        'suffix' => $this->l('días'),
                        'desc'   => $this->l('Mínimo legal: 14 días naturales desde la entrega. Puedes ampliarlo, no reducirlo. La fecha de entrega real de un pedido se puede corregir en la ficha del pedido.'),
                    ],
                    [
                        'type'    => 'checkbox',
                        'label'   => $this->l('Estados que significan "entregado"'),
                        'name'    => 'JOSRA_DESIST_ESTADOS_ENTREGADO',
                        'tab'     => 'plazos',
                        'values'  => ['query' => $orderStatesQuery, 'id' => 'id', 'name' => 'name'],
                        'desc'    => $this->l('El plazo empieza el día siguiente a la última vez que el pedido pasa a uno de estos estados (si se entrega por partes, cuenta la última entrega). Marca los de tu tienda: "Entregado", "Recogido en tienda"... No marques "Enviado": el plazo cuenta desde que el cliente lo recibe.'),
                    ],
                    [
                        'type'   => 'switch',
                        'label'  => $this->l('Permitir desistir antes de la entrega'),
                        'name'   => 'JOSRA_DESIST_ANTES_ENTREGA',
                        'tab'    => 'plazos',
                        'values' => $sw,
                        'desc'   => $this->l('La ley permite al consumidor desistir desde que hace el pedido, aunque aún no lo haya recibido. Si lo desactivas, el botón del pedido solo aparece cuando está entregado: hazlo bajo tu responsabilidad.'),
                    ],
                    [
                        'type'   => 'text',
                        'label'  => $this->l('Plazo para reembolsar'),
                        'name'   => 'JOSRA_DESIST_SLA_REEMBOLSO',
                        'tab'    => 'plazos',
                        'class'  => 'fixed-width-sm',
                        'suffix' => $this->l('días'),
                        'desc'   => $this->l('Desde que el cliente comunica el desistimiento (art. 13: 14 días como máximo). La tarea programada te avisa por correo 3 días antes de que venza.'),
                    ],
                    [
                        'type'    => 'checkbox',
                        'label'   => $this->l('Estados de pedido que cierran la solicitud como reembolsada'),
                        'name'    => 'JOSRA_DESIST_ESTADOS_REEMBOLSO',
                        'tab'     => 'plazos',
                        'values'  => ['query' => $orderStatesQuery, 'id' => 'id', 'name' => 'name'],
                        'desc'    => $this->l('Al pasar el pedido a uno de estos estados, su solicitud abierta se marca como reembolsada.'),
                    ],
                    // ---- RETENCIÓN ----
                    [
                        'type'   => 'switch',
                        'label'  => $this->l('Ofrecer saldo en tienda o cambio'),
                        'name'   => 'JOSRA_DESIST_RETENCION',
                        'tab'    => 'retencion',
                        'values' => $sw,
                        'desc'   => $this->l('Tras registrar la solicitud, se ofrecen alternativas. El cliente puede ignorarlas y seguir con el desistimiento.'),
                    ],
                    [
                        'type'   => 'text',
                        'label'  => $this->l('Bonificación sobre el saldo en tienda'),
                        'name'   => 'JOSRA_DESIST_BONO_PORCENT',
                        'tab'    => 'retencion',
                        'class'  => 'fixed-width-sm',
                        'suffix' => '%',
                        'desc'   => $this->l('Ejemplo: 10 → 110 € de saldo por cada 100 € devueltos. 0 para no ofrecer saldo.'),
                    ],
                    // ---- TEXTOS Y DISEÑO ----
                    [
                        'type'  => 'text',
                        'label' => $this->l('Texto del botón'),
                        'name'  => 'JOSRA_DESIST_TEXTO_BOTON',
                        'tab'   => 'textos',
                        'desc'  => $this->l('La Directiva pide un texto inequívoco, como "Desistir del contrato aquí". Evita "Contáctanos" o "Gestionar pedido".'),
                    ],
                    [
                        'type'  => 'color',
                        'label' => $this->l('Color del botón'),
                        'name'  => 'JOSRA_DESIST_COLOR_BOTON',
                        'tab'   => 'textos',
                    ],
                    // ---- CORREOS ----
                    [
                        'type'   => 'switch',
                        'label'  => $this->l('Enviar acuse de recibo al cliente'),
                        'name'   => 'JOSRA_DESIST_EMAIL',
                        'tab'    => 'notif',
                        'values' => $sw,
                        'desc'   => $this->l('Obligatorio por la Directiva: acuse en soporte duradero, sin demora. Va con el PDF adjunto.'),
                    ],
                    [
                        'type'   => 'switch',
                        'label'  => $this->l('Añadir la información de desistimiento al correo de confirmación del pedido'),
                        'name'   => 'JOSRA_DESIST_EMAIL_PEDIDO',
                        'tab'    => 'notif',
                        'values' => $sw,
                        'desc'   => $this->l('La ley exige darla en soporte duradero al confirmar el contrato (art. 8.7): plazo, cómo desistir, enlace al botón y al formulario modelo.'),
                    ],
                    [
                        'type'   => 'switch',
                        'label'  => $this->l('Avisar al cliente al aprobar, rechazar o reembolsar'),
                        'name'   => 'JOSRA_DESIST_EMAIL_DECISION',
                        'tab'    => 'notif',
                        'values' => $sw,
                    ],
                    [
                        'type'  => 'text',
                        'label' => $this->l('Email del comercio para avisos'),
                        'name'  => 'JOSRA_DESIST_EMAIL_COPIA',
                        'tab'   => 'notif',
                        'desc'  => $this->l('Recibe cada solicitud nueva, las cancelaciones y los avisos de plazo. Vacío: se usa el email de la tienda para los avisos de plazo y no se avisa de las solicitudes nuevas.'),
                    ],
                    [
                        'type'  => 'text',
                        'label' => $this->l('Email remitente'),
                        'name'  => 'JOSRA_DESIST_EMAIL_REMITENTE',
                        'tab'   => 'notif',
                        'desc'  => $this->l('Vacío: el email de la tienda.'),
                    ],
                    [
                        'type'  => 'text',
                        'label' => $this->l('Email de respuesta (Reply-To)'),
                        'name'  => 'JOSRA_DESIST_EMAIL_REPLYTO',
                        'tab'   => 'notif',
                        'desc'  => $this->l('Donde llegan las respuestas del cliente. Vacío: no se añade.'),
                    ],
                    // ---- FILTROS Y EXENCIONES ----
                    [
                        'type'    => 'checkbox',
                        'label'   => $this->l('Transportistas excluidos'),
                        'name'    => 'JOSRA_DESIST_CARRIERS_EXCLUIDOS',
                        'tab'     => 'filtros',
                        'values'  => ['query' => $carriersQuery, 'id' => 'id', 'name' => 'name'],
                        'desc'    => $this->l('Los pedidos enviados con estos transportistas no pueden desistir (por ejemplo, recogida en tienda física).'),
                    ],
                    [
                        'type'    => 'checkbox',
                        'label'   => $this->l('Estados de pedido excluidos'),
                        'name'    => 'JOSRA_DESIST_ESTADOS_EXCLUIDOS',
                        'tab'     => 'filtros',
                        'values'  => ['query' => $orderStatesQuery, 'id' => 'id', 'name' => 'name'],
                        'desc'    => $this->l('Además de estos, nunca se puede desistir de un pedido cancelado, reembolsado o con error de pago.'),
                    ],
                    [
                        'type'    => 'checkbox',
                        'label'   => $this->l('Grupos de cliente profesionales (B2B)'),
                        'name'    => 'JOSRA_DESIST_GRUPOS_B2B_EXCLUIDOS',
                        'tab'     => 'filtros',
                        'values'  => ['query' => $groupsQuery, 'id' => 'id', 'name' => 'name'],
                        'desc'    => $this->l('El derecho de desistimiento es solo de los consumidores.'),
                    ],
                    [
                        'type'   => 'switch',
                        'label'  => $this->l('Excluir pedidos a nombre de una empresa'),
                        'name'   => 'JOSRA_DESIST_EXCLUIR_SI_EMPRESA',
                        'tab'    => 'filtros',
                        'values' => $sw,
                        'desc'   => $this->l('Si la dirección de facturación tiene Empresa y NIF-IVA, se trata como B2B.'),
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Guardar'),
                ],
            ],
        ]]);
    }

    /* =========================================================
     *  LISTA DE SOLICITUDES (HelperList)
     * ========================================================= */

    private function renderSolicitudesTable()
    {
        $filtroEstado = (string) Tools::getValue('josra_filtro_estado', '');
        $busqueda = trim((string) Tools::getValue('josra_buscar', ''));
        $estados = $this->getEstados();

        $where = '1';
        if ($filtroEstado === 'abiertas') {
            $where .= ' AND d.`estado` NOT IN (\'' . implode('\',\'', self::ESTADOS_CERRADOS) . '\')';
        } elseif ($filtroEstado !== '' && isset($estados[$filtroEstado])) {
            $where .= ' AND d.`estado` = \'' . pSQL($filtroEstado) . '\'';
        }
        if ($busqueda !== '') {
            $b = pSQL($busqueda);
            $where .= ' AND (d.`reference` LIKE \'%' . $b . '%\' OR d.`email` LIKE \'%' . $b . '%\' OR d.`nombre` LIKE \'%' . $b . '%\''
                . (ctype_digit($busqueda) ? ' OR d.`id_desistimiento` = ' . (int) $busqueda . ' OR d.`id_order` = ' . (int) $busqueda : '') . ')';
        }

        $rows = Db::getInstance()->executeS(
            'SELECT d.*,
                (SELECT IFNULL(SUM(l.`cantidad`), 0) FROM `' . _DB_PREFIX_ . 'josra_desistimiento_linea` l WHERE l.`id_desistimiento` = d.`id_desistimiento`) AS unidades,
                (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'josra_desistimiento_adjunto` a WHERE a.`id_desistimiento` = d.`id_desistimiento`) AS fotos
             FROM `' . _DB_PREFIX_ . 'josra_desistimiento` d
             WHERE ' . $where . '
             ORDER BY d.`fecha_solicitud` DESC
             LIMIT 200'
        );
        $rows = $rows ?: [];
        foreach ($rows as &$row) {
            $row['unidades'] = (int) $row['unidades'] > 0 ? (int) $row['unidades'] : $this->l('Pedido completo');
        }
        unset($row);

        // Filtro nativo sencillo: estado + búsqueda
        $opciones = '<option value="">' . $this->l('Todas') . '</option>'
            . '<option value="abiertas"' . ($filtroEstado === 'abiertas' ? ' selected' : '') . '>' . $this->l('Por gestionar') . '</option>';
        foreach ($estados as $clave => $estado) {
            $opciones .= '<option value="' . $clave . '"' . ($filtroEstado === $clave ? ' selected' : '') . '>' . htmlspecialchars($estado['label']) . '</option>';
        }
        $filtro = '<form method="get" action="' . htmlspecialchars($this->getAdminUrl([], false)) . '" class="form-inline" style="margin-bottom:10px">'
            . $this->camposOcultosUrl($this->getAdminUrl())
            . '<div class="form-group"><select name="josra_filtro_estado" class="form-control">' . $opciones . '</select></div> '
            . '<div class="form-group"><input type="text" name="josra_buscar" class="form-control" value="' . htmlspecialchars($busqueda) . '" placeholder="' . $this->l('Referencia, email, nombre o nº') . '"></div> '
            . '<button type="submit" class="btn btn-default"><i class="icon-search"></i> ' . $this->l('Filtrar') . '</button>'
            . '</form>';

        $helper = new HelperList();
        $helper->shopLinkType = '';
        $helper->simple_header = true;
        $helper->identifier = 'id_desistimiento';
        $helper->table = 'josra_desistimiento';
        $helper->actions = ['view'];
        $helper->show_toolbar = false;
        $helper->module = $this;
        $helper->no_link = false;
        $helper->title = sprintf($this->l('Solicitudes de desistimiento (%d)'), count($rows));
        $helper->listTotal = count($rows);
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = $this->getAdminUrl([], false);

        $campos = [
            'id_desistimiento' => ['title' => $this->l('Nº'), 'class' => 'fixed-width-xs', 'search' => false],
            'reference'        => ['title' => $this->l('Pedido'), 'search' => false],
            'nombre'           => ['title' => $this->l('Cliente'), 'search' => false],
            'motivo'           => ['title' => $this->l('Motivo'), 'callback' => 'renderMotivoLista', 'callback_object' => $this, 'search' => false],
            'unidades'         => ['title' => $this->l('Unidades'), 'class' => 'fixed-width-sm', 'search' => false],
            'fotos'            => ['title' => $this->l('Fotos'), 'class' => 'fixed-width-xs', 'search' => false],
            'estado'           => ['title' => $this->l('Estado'), 'callback' => 'renderEstadoLista', 'callback_object' => $this, 'search' => false],
            'fecha_solicitud'  => ['title' => $this->l('Fecha'), 'callback' => 'renderFechaLista', 'callback_object' => $this, 'search' => false],
            'fecha_limite'     => ['title' => $this->l('Reembolsar antes de'), 'callback' => 'renderPlazoLista', 'callback_object' => $this, 'search' => false],
        ];

        return '<div class="panel"><div class="panel-heading"><i class="icon-filter"></i> ' . $this->l('Buscar solicitudes') . '</div>'
            . $filtro . '</div>'
            . $helper->generateList($rows, $campos);
    }

    /** Campos ocultos con los parámetros de una URL (para formularios GET) */
    private function camposOcultosUrl($url)
    {
        $html = '';
        $query = parse_url($url, PHP_URL_QUERY);
        parse_str((string) $query, $params);
        foreach ($params as $k => $v) {
            $html .= '<input type="hidden" name="' . htmlspecialchars($k) . '" value="' . htmlspecialchars($v) . '">';
        }

        return $html;
    }

    /* =========================================================
     *  DETALLE DE UNA SOLICITUD
     * ========================================================= */

    public function getSolicitud($idDesistimiento)
    {
        $row = Db::getInstance()->getRow(
            'SELECT * FROM `' . _DB_PREFIX_ . 'josra_desistimiento` WHERE `id_desistimiento` = ' . (int) $idDesistimiento
        );

        return $row ?: null;
    }

    public function getLineasSolicitud($idDesistimiento)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'josra_desistimiento_linea`
             WHERE `id_desistimiento` = ' . (int) $idDesistimiento . ' ORDER BY `id_linea` ASC'
        );

        return $rows ?: [];
    }

    public function getAdjuntosSolicitud($idDesistimiento)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'josra_desistimiento_adjunto`
             WHERE `id_desistimiento` = ' . (int) $idDesistimiento . ' ORDER BY `id_adjunto` ASC'
        );

        return $rows ?: [];
    }

    private function renderDetalleSolicitud($idDesistimiento)
    {
        $s = $this->getSolicitud($idDesistimiento);
        if (!$s) {
            return '';
        }
        $id = (int) $s['id_desistimiento'];
        $h = function ($v) {
            return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        };
        $estados = $this->getEstados();
        $claseEstado = isset($estados[$s['estado']]) ? $estados[$s['estado']]['clase'] : 'default';
        $urlVolver = $this->getAdminUrl();
        $urlAccion = $this->getAdminUrl(['josra_ver' => 1, 'id_desistimiento' => $id]);

        $enlacePedido = '';
        if ((int) $s['id_order']) {
            $enlacePedido = $this->context->link->getAdminLink('AdminOrders', true, [], ['id_order' => (int) $s['id_order'], 'vieworder' => 1]);
            if (strpos($enlacePedido, 'id_order') === false) {
                $enlacePedido .= '&id_order=' . (int) $s['id_order'] . '&vieworder';
            }
        }

        $html = '<div class="panel">'
            . '<div class="panel-heading"><i class="icon-undo"></i> ' . sprintf($this->l('Solicitud de desistimiento #JOSRA-%d'), $id)
            . ' <span class="label label-' . $claseEstado . '">' . $h($this->getEstadoLabel($s['estado'])) . '</span>'
            . '<span class="panel-heading-action"><a class="btn btn-default" href="' . $h($urlVolver) . '"><i class="icon-arrow-left"></i> ' . $this->l('Volver a la lista') . '</a></span>'
            . '</div>'
            . '<div class="row">'
            . '<div class="col-lg-6"><table class="table">'
            . '<tr><td><strong>' . $this->l('Pedido') . '</strong></td><td>' . ($enlacePedido ? '<a href="' . $h($enlacePedido) . '">' . $h($s['reference']) . '</a>' : $h($s['reference'])) . '</td></tr>'
            . '<tr><td><strong>' . $this->l('Cliente') . '</strong></td><td>' . $h($s['nombre']) . ' · <a href="mailto:' . $h($s['email']) . '">' . $h($s['email']) . '</a></td></tr>'
            . '<tr><td><strong>' . $this->l('Motivo') . '</strong></td><td>' . $h($this->getMotivoLabel($s['motivo'])) . '</td></tr>'
            . '<tr><td><strong>' . $this->l('Comentario') . '</strong></td><td>' . ($s['comentario'] !== '' && $s['comentario'] !== null ? nl2br($h($s['comentario'])) : '—') . '</td></tr>'
            . '<tr><td><strong>' . $this->l('Decisión del cliente') . '</strong></td><td>' . $h($this->getOpcionRetencionLabel($s['opcion_retencion'])) . '</td></tr>'
            . '<tr><td><strong>' . $this->l('IP') . '</strong></td><td>' . $h($s['ip']) . '</td></tr>'
            . '</table></div>'
            . '<div class="col-lg-6"><table class="table">'
            . '<tr><td><strong>' . $this->l('Solicitada') . '</strong></td><td>' . $this->formatearFecha($s['fecha_solicitud']) . '</td></tr>'
            . '<tr><td><strong>' . $this->l('Aprobada') . '</strong></td><td>' . $this->formatearFecha($s['fecha_aprobado']) . '</td></tr>'
            . '<tr><td><strong>' . $this->l('Producto recibido') . '</strong></td><td>' . $this->formatearFecha($s['fecha_recibido']) . '</td></tr>'
            . '<tr><td><strong>' . $this->l('Reembolsada') . '</strong></td><td>' . $this->formatearFecha($s['fecha_reembolsado']) . '</td></tr>'
            . '<tr><td><strong>' . $this->l('Rechazada') . '</strong></td><td>' . $this->formatearFecha($s['fecha_rechazado'])
            . ($s['motivo_rechazo'] ? '<br><em>' . nl2br($h($s['motivo_rechazo'])) . '</em>' : '') . '</td></tr>'
            . '<tr><td><strong>' . $this->l('Cancelada por el cliente') . '</strong></td><td>' . $this->formatearFecha($s['fecha_cancelado']) . '</td></tr>'
            . '<tr><td><strong>' . $this->l('Reembolsar antes de') . '</strong></td><td>' . $this->renderPlazoLista($s['fecha_limite'], $s) . '</td></tr>'
            . '</table></div>'
            . '</div></div>';

        // ---- Productos ----
        $lineas = $this->getLineasSolicitud($id);
        $html .= '<div class="panel"><div class="panel-heading"><i class="icon-shopping-cart"></i> ' . $this->l('Productos que devuelve') . '</div>';
        if (empty($lineas)) {
            $html .= '<p>' . $this->l('Pedido completo (solicitud anterior a la versión 1.4.0, sin detalle por productos).') . '</p>';
        } else {
            $html .= '<table class="table"><thead><tr><th>' . $this->l('Producto') . '</th><th>' . $this->l('Referencia') . '</th><th class="text-center">' . $this->l('Unidades') . '</th><th class="text-right">' . $this->l('Precio unidad') . '</th><th class="text-right">' . $this->l('Total') . '</th></tr></thead><tbody>';
            $total = 0;
            $currency = (int) $s['id_order'] ? Currency::getCurrencyInstance((int) (new Order((int) $s['id_order']))->id_currency) : $this->context->currency;
            foreach ($lineas as $l) {
                $sub = (float) $l['precio_unitario'] * (int) $l['cantidad'];
                $total += $sub;
                $html .= '<tr><td>' . $h($l['nombre_producto']) . '</td><td>' . $h($l['referencia_producto']) . '</td><td class="text-center">' . (int) $l['cantidad'] . '</td>'
                    . '<td class="text-right">' . $h($this->formatearPrecio($l['precio_unitario'], $currency)) . '</td>'
                    . '<td class="text-right">' . $h($this->formatearPrecio($sub, $currency)) . '</td></tr>';
            }
            $html .= '<tr><td colspan="4" class="text-right"><strong>' . $this->l('Importe de los productos (IVA incl.)') . '</strong></td><td class="text-right"><strong>' . $h($this->formatearPrecio($total, $currency)) . '</strong></td></tr>';
            $html .= '</tbody></table>';
            $html .= '<p class="help-block">' . $this->l('Si devuelve todo el pedido, el reembolso incluye también los gastos de envío estándar (art. 13).') . '</p>';
        }
        $html .= '</div>';

        // ---- Fotos ----
        $adjuntos = $this->getAdjuntosSolicitud($id);
        if (!empty($adjuntos)) {
            $html .= '<div class="panel"><div class="panel-heading"><i class="icon-picture"></i> ' . $this->l('Fotos del cliente') . '</div><div class="row">';
            foreach ($adjuntos as $a) {
                $url = $this->getAdminUrl(['josra_adjunto' => (int) $a['id_adjunto']]);
                $html .= '<div class="col-xs-6 col-sm-4 col-md-3" style="margin-bottom:15px">'
                    . '<a href="' . $h($url) . '" target="_blank" class="thumbnail"><img src="' . $h($url) . '" alt="" style="max-height:160px;width:auto"></a>'
                    . '<small>' . $h($a['nombre_original']) . ' · ' . round((int) $a['tamano'] / 1024) . ' KB</small></div>';
            }
            $html .= '</div></div>';
        }

        // ---- Acciones ----
        $abierta = !in_array($s['estado'], self::ESTADOS_CERRADOS, true);
        $token = '<input type="hidden" name="id_desistimiento" value="' . $id . '">';
        $html .= '<div class="panel"><div class="panel-heading"><i class="icon-cogs"></i> ' . $this->l('Acciones') . '</div>';

        if ($abierta) {
            $html .= '<form method="post" action="' . $h($urlAccion) . '" class="form-horizontal">' . $token . '<div class="form-group">';
            if (in_array($s['estado'], ['pendiente', 'retenido'], true)) {
                $html .= '<button type="submit" name="josra_accion" value="aprobar" class="btn btn-success"><i class="icon-check"></i> ' . $this->l('Aprobar') . '</button> ';
            }
            if (!(int) $s['bienes_recibidos']) {
                $html .= '<button type="submit" name="josra_accion" value="marcar_recibido" class="btn btn-default"><i class="icon-truck"></i> ' . $this->l('Producto recibido') . '</button> ';
            }
            $html .= '<button type="submit" name="josra_accion" value="marcar_reembolsado" class="btn btn-primary" onclick="return confirm(\'' . addslashes($this->l('¿Marcar como reembolsada? Se cierra la solicitud.')) . '\');"><i class="icon-money"></i> ' . $this->l('Reembolsado') . '</button> ';
            $html .= '</div></form>';

            $html .= '<form method="post" action="' . $h($urlAccion) . '">' . $token
                . '<div class="form-group"><label>' . $this->l('Rechazar la solicitud') . '</label>'
                . '<textarea name="josra_motivo_rechazo" class="form-control" rows="2" required placeholder="' . $h($this->l('Motivo del rechazo (obligatorio, se envía al cliente). Ej.: el producto está precintado y se ha abierto (art. 16.e).')) . '"></textarea></div>'
                . '<button type="submit" name="josra_accion" value="rechazar" class="btn btn-danger" onclick="return confirm(\'' . addslashes($this->l('¿Rechazar la solicitud? Se avisa al cliente.')) . '\');"><i class="icon-remove"></i> ' . $this->l('Rechazar') . '</button>'
                . '</form><hr>';
        }

        $html .= '<form method="post" action="' . $h($urlAccion) . '">' . $token
            . '<div class="form-group"><label>' . $this->l('Nota interna (no la ve el cliente)') . '</label>'
            . '<textarea name="josra_nota" class="form-control" rows="2"></textarea></div>'
            . '<button type="submit" name="josra_accion" value="nota" class="btn btn-default"><i class="icon-save"></i> ' . $this->l('Guardar nota') . '</button> '
            . '<button type="submit" name="josra_accion" value="reenviar_acuse" class="btn btn-default"><i class="icon-envelope"></i> ' . $this->l('Reenviar acuse al cliente') . '</button> '
            . '<a class="btn btn-default" href="' . $h($this->getAdminUrl(['josra_pdf' => $id])) . '" target="_blank"><i class="icon-file-text"></i> ' . $this->l('Ver acuse en PDF') . '</a>'
            . '</form>';

        if (!empty($s['notas_internas'])) {
            $html .= '<hr><h4>' . $this->l('Notas internas') . '</h4><pre style="white-space:pre-wrap">' . $h($s['notas_internas']) . '</pre>';
        }
        $html .= '</div>';

        // ---- Historial ----
        $html .= '<div class="panel"><div class="panel-heading"><i class="icon-time"></i> ' . $this->l('Historial') . '</div>';
        $html .= !empty($s['auditoria'])
            ? '<pre style="white-space:pre-wrap">' . $h($s['auditoria']) . '</pre>'
            : '<p>' . $this->l('Sin movimientos registrados.') . '</p>';
        $html .= '</div>';

        return $html;
    }

    public function getOpcionRetencionLabel($opcion)
    {
        $labels = [
            'saldo'     => $this->l('Saldo en tienda con bonificación'),
            'cambio'    => $this->l('Cambio de producto'),
            'continuar' => $this->l('Continuar con el reembolso'),
        ];

        return isset($labels[$opcion]) ? $labels[$opcion] : '—';
    }

    public function formatearPrecio($importe, $currency = null)
    {
        $currency = $currency ?: $this->context->currency;
        if (isset($this->context->currentLocale) && $this->context->currentLocale && method_exists($this->context->currentLocale, 'formatPrice')) {
            return $this->context->currentLocale->formatPrice((float) $importe, $currency->iso_code);
        }

        return Tools::displayPrice((float) $importe, $currency);
    }

    /* =========================================================
     *  KPIs
     * ========================================================= */

    private function renderKpiPanel()
    {
        $tabla = _DB_PREFIX_ . 'josra_desistimiento';
        $cerrados = '\'' . implode('\',\'', self::ESTADOS_CERRADOS) . '\'';

        $porGestionar = (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . $tabla . '` WHERE `estado` NOT IN (' . $cerrados . ')'
        );
        $vencidas = (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . $tabla . '`
             WHERE `estado` NOT IN (' . $cerrados . ') AND `reembolsado` = 0
             AND `fecha_limite` IS NOT NULL AND `fecha_limite` < NOW()'
        );
        $vencen = (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . $tabla . '`
             WHERE `estado` NOT IN (' . $cerrados . ') AND `reembolsado` = 0
             AND `fecha_limite` IS NOT NULL AND `fecha_limite` BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 3 DAY)'
        );
        $resueltasMes = (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . $tabla . '`
             WHERE `estado` IN (\'procesado\', \'completado\', \'rechazado\')
             AND `fecha_procesado` >= \'' . pSQL(date('Y-m-01 00:00:00')) . '\''
        );

        $kpis = [
            ['label' => $this->l('Por gestionar'),             'valor' => $porGestionar, 'clase' => 'text-warning', 'filtro' => 'abiertas'],
            ['label' => $this->l('Plazo de reembolso vencido'), 'valor' => $vencidas,     'clase' => 'text-danger',  'filtro' => 'abiertas'],
            ['label' => $this->l('Vencen en 3 días'),          'valor' => $vencen,       'clase' => 'text-warning', 'filtro' => 'abiertas'],
            ['label' => $this->l('Resueltas este mes'),        'valor' => $resueltasMes, 'clase' => 'text-success', 'filtro' => ''],
        ];

        $html = '<div class="panel"><div class="panel-heading"><i class="icon-dashboard"></i> ' . $this->l('Resumen') . '</div><div class="row">';
        foreach ($kpis as $kpi) {
            $html .= '<div class="col-lg-3 col-sm-6 text-center">'
                . '<a href="' . htmlspecialchars($this->getAdminUrl(['josra_filtro_estado' => $kpi['filtro']])) . '" style="text-decoration:none">'
                . '<div class="' . $kpi['clase'] . '" style="font-size:28px;font-weight:600">' . (int) $kpi['valor'] . '</div>'
                . '<div class="text-muted">' . htmlspecialchars($kpi['label']) . '</div></a></div>';
        }
        $html .= '</div></div>';

        return $html;
    }

    /* =========================================================
     *  TAREA PROGRAMADA
     * ========================================================= */

    private function renderCronPanel()
    {
        $url = $this->context->link->getModuleLink($this->name, 'cron', ['token' => Configuration::get('JOSRA_DESIST_CRON_TOKEN')], true);
        $log = $this->getCronLog();

        $html = '<div class="panel"><div class="panel-heading"><i class="icon-time"></i> ' . $this->l('Tarea programada') . '</div>'
            . '<p>' . $this->l('Programa en tu hosting (Plesk > Tareas programadas, o el cron del servidor) una llamada diaria a esta dirección. Te avisa por correo de las solicitudes cuyo plazo de reembolso vence en 3 días o ya ha vencido. Las solicitudes nunca se cierran solas: el derecho del cliente no caduca porque la tienda no responda.') . '</p>'
            . '<div class="form-group"><label>' . $this->l('Dirección de la tarea') . '</label>'
            . '<input type="text" class="form-control" readonly value="' . htmlspecialchars($url) . '" onclick="this.select();"></div>';

        if (empty($log)) {
            $html .= '<div class="alert alert-warning">' . $this->l('La tarea programada no se ha ejecutado nunca. Sin ella no recibirás los avisos de plazo.') . '</div>';
        } else {
            $ultima = $log[0];
            $hace = time() - (int) $ultima['ts'];
            $html .= '<div class="alert ' . ($hace > 2 * 86400 ? 'alert-warning' : 'alert-success') . '">'
                . sprintf($this->l('Última ejecución: %s.'), date('d/m/Y H:i', (int) $ultima['ts']))
                . ($hace > 2 * 86400 ? ' ' . $this->l('Hace más de 2 días: revisa que la tarea siga programada.') : '')
                . '</div>';
            $html .= '<table class="table"><thead><tr><th>' . $this->l('Fecha') . '</th><th>' . $this->l('Avisos de plazo') . '</th><th>' . $this->l('Duración') . '</th><th>' . $this->l('Resultado') . '</th></tr></thead><tbody>';
            foreach ($log as $e) {
                $html .= '<tr><td>' . date('d/m/Y H:i', (int) $e['ts']) . '</td><td>' . (int) $e['avisos'] . '</td><td>' . (int) $e['ms'] . ' ms</td><td>' . htmlspecialchars($e['msg']) . '</td></tr>';
            }
            $html .= '</tbody></table>';
        }

        $html .= '<form method="post" action="' . htmlspecialchars($this->getAdminUrl()) . '">'
            . '<button type="submit" name="submit_josra_regenerar_token" class="btn btn-default" onclick="return confirm(\'' . addslashes($this->l('La dirección actual dejará de funcionar. ¿Seguir?')) . '\');"><i class="icon-refresh"></i> ' . $this->l('Cambiar la clave de la dirección') . '</button>'
            . '</form></div>';

        return $html;
    }

    public function getCronLog()
    {
        $log = json_decode((string) Configuration::get('JOSRA_DESIST_CRON_LOG'), true);

        return is_array($log) ? $log : [];
    }

    public function addCronLog($avisos, $ms, $msg)
    {
        $log = $this->getCronLog();
        array_unshift($log, ['ts' => time(), 'avisos' => (int) $avisos, 'ms' => (int) $ms, 'msg' => Tools::substr((string) $msg, 0, 200)]);
        Configuration::updateValue('JOSRA_DESIST_CRON_LOG', json_encode(array_slice($log, 0, 10)));
    }

    /**
     * Avisa al comercio de las solicitudes cuyo plazo de reembolso vence en 3 días
     * o ya ha vencido (un solo correo con todas). Devuelve cuántas se avisan.
     */
    public function ejecutarCron()
    {
        $inicio = microtime(true);
        $cerrados = '\'' . implode('\',\'', self::ESTADOS_CERRADOS) . '\'';
        $rows = Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'josra_desistimiento`
             WHERE `estado` NOT IN (' . $cerrados . ')
             AND `reembolsado` = 0 AND `recordatorio_enviado` = 0
             AND `fecha_limite` IS NOT NULL
             AND `fecha_limite` <= DATE_ADD(NOW(), INTERVAL 3 DAY)
             ORDER BY `fecha_limite` ASC'
        );
        $rows = $rows ?: [];

        if (empty($rows)) {
            $this->addCronLog(0, (microtime(true) - $inicio) * 1000, $this->l('Nada que avisar.'));

            return ['ok' => true, 'avisos' => 0];
        }

        $html = '<table cellpadding="6" style="border-collapse:collapse;width:100%"><tr style="background:#f2f2f2"><th align="left">Nº</th><th align="left">' . $this->l('Pedido') . '</th><th align="left">' . $this->l('Cliente') . '</th><th align="left">' . $this->l('Estado') . '</th><th align="left">' . $this->l('Reembolsar antes de') . '</th></tr>';
        $txt = '';
        foreach ($rows as $r) {
            $vencida = strtotime($r['fecha_limite']) < time();
            $html .= '<tr style="border-bottom:1px solid #eee"><td>#JOSRA-' . (int) $r['id_desistimiento'] . '</td><td>' . htmlspecialchars($r['reference']) . '</td><td>' . htmlspecialchars($r['nombre']) . '</td><td>' . htmlspecialchars($this->getEstadoLabel($r['estado'])) . '</td><td' . ($vencida ? ' style="color:#c0392b;font-weight:bold"' : '') . '>' . $this->formatearFecha($r['fecha_limite'], false) . ($vencida ? ' (' . $this->l('vencido') . ')' : '') . '</td></tr>';
            $txt .= '#JOSRA-' . (int) $r['id_desistimiento'] . ' · ' . $r['reference'] . ' · ' . $r['nombre'] . ' · ' . $this->formatearFecha($r['fecha_limite'], false) . ($vencida ? ' (' . $this->l('vencido') . ')' : '') . "\n";
        }
        $html .= '</table>';

        $destino = $this->getEmailComercio(true);
        $idLang = (int) Configuration::get('PS_LANG_DEFAULT');
        $enviado = $this->enviarCorreo('desistimiento_recordatorio', $idLang, sprintf($this->l('Desistimientos con el plazo de reembolso a punto de vencer (%d)'), count($rows)), [
            '{listado_html}' => $html,
            '{listado_txt}'  => $txt,
            '{total}'        => count($rows),
        ], $destino, Configuration::get('PS_SHOP_NAME'));

        if ($enviado) {
            foreach ($rows as $r) {
                Db::getInstance()->update('josra_desistimiento', ['recordatorio_enviado' => 1], 'id_desistimiento = ' . (int) $r['id_desistimiento']);
                $this->addAuditoria((int) $r['id_desistimiento'], $this->l('Aviso de plazo de reembolso enviado al comercio (tarea programada).'));
            }
            $msg = sprintf($this->l('Aviso enviado a %s.'), $destino);
        } else {
            $msg = sprintf($this->l('No se pudo enviar el aviso a %s: revisa la configuración de correo de PrestaShop.'), $destino);
        }
        $this->addCronLog($enviado ? count($rows) : 0, (microtime(true) - $inicio) * 1000, $msg);

        return ['ok' => (bool) $enviado, 'avisos' => $enviado ? count($rows) : 0, 'mensaje' => $msg];
    }

    /* =========================================================
     *  EXCLUSIONES POR PRODUCTO / CATEGORÍA / FABRICANTE / PROVEEDOR
     * ========================================================= */

    private function getNombreObjeto($tipo, $id)
    {
        $idLang = (int) $this->context->language->id;
        switch ($tipo) {
            case 'producto':
                $nombre = Product::getProductName((int) $id, null, $idLang);
                break;
            case 'categoria':
                $c = new Category((int) $id, $idLang);
                $nombre = Validate::isLoadedObject($c) ? $c->name : '';
                break;
            case 'fabricante':
                $nombre = Manufacturer::getNameById((int) $id);
                break;
            case 'proveedor':
                $nombre = Supplier::getNameById((int) $id);
                break;
            default:
                $nombre = '';
        }

        return $nombre ?: '';
    }

    private function renderExclusionesPanel()
    {
        $url = htmlspecialchars($this->getAdminUrl());
        $rows = Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'josra_desistimiento_exclusion` ORDER BY `tipo`, `id_objeto`'
        );

        $tipoLabels = [
            'producto'   => $this->l('Producto'),
            'categoria'  => $this->l('Categoría'),
            'fabricante' => $this->l('Fabricante'),
            'proveedor'  => $this->l('Proveedor'),
        ];
        $modoLabels = [
            'excluir' => $this->l('Sin derecho de desistimiento'),
            'ampliar' => $this->l('Plazo ampliado'),
        ];

        $html = '<div class="panel"><div class="panel-heading"><i class="icon-ban"></i> ' . $this->l('Exenciones por producto, categoría, fabricante o proveedor') . '</div>'
            . '<p>' . $this->l('Art. 16 Directiva 2011/83/UE: productos a medida o personalizados, perecederos, precintados por higiene una vez abiertos, grabaciones o software desprecintados, prensa... También puedes dar más días a ciertos productos. Manda la regla del producto; si no hay, la de cualquiera de sus categorías, luego fabricante y luego proveedor. Si un pedido mezcla productos, el cliente solo puede devolver los que tienen derecho.') . '</p>'
            . '<form method="post" action="' . $url . '" class="form-inline" style="margin-bottom:15px">'
            . '<div class="form-group"><select name="josra_exclusion_tipo" class="form-control">';
        foreach ($tipoLabels as $k => $v) {
            $html .= '<option value="' . $k . '">' . $v . '</option>';
        }
        $html .= '</select></div> '
            . '<div class="form-group"><input type="number" name="josra_exclusion_id_objeto" class="form-control" min="1" required placeholder="' . $this->l('ID') . '" style="width:110px"></div> '
            . '<div class="form-group"><select name="josra_exclusion_modo" class="form-control">';
        foreach ($modoLabels as $k => $v) {
            $html .= '<option value="' . $k . '">' . $v . '</option>';
        }
        $html .= '</select></div> '
            . '<div class="form-group"><input type="number" name="josra_exclusion_dias_ampliados" class="form-control" min="15" placeholder="' . $this->l('Días (si se amplía)') . '" style="width:160px"></div> '
            . '<button type="submit" name="submit_josra_exclusion_add" class="btn btn-default"><i class="icon-plus"></i> ' . $this->l('Añadir regla') . '</button>'
            . '</form>';

        if (empty($rows)) {
            $html .= '<p class="text-muted">' . $this->l('No hay reglas: todos los productos tienen el plazo general.') . '</p>';
        } else {
            $html .= '<table class="table"><thead><tr><th>' . $this->l('Tipo') . '</th><th>' . $this->l('ID') . '</th><th>' . $this->l('Nombre') . '</th><th>' . $this->l('Regla') . '</th><th>' . $this->l('Días') . '</th><th></th></tr></thead><tbody>';
            foreach ($rows as $r) {
                $nombre = $this->getNombreObjeto($r['tipo'], (int) $r['id_objeto']);
                $html .= '<tr><td>' . (isset($tipoLabels[$r['tipo']]) ? $tipoLabels[$r['tipo']] : htmlspecialchars($r['tipo'])) . '</td>'
                    . '<td>' . (int) $r['id_objeto'] . '</td>'
                    . '<td>' . ($nombre !== '' ? htmlspecialchars($nombre) : '<span class="text-danger">' . $this->l('No existe') . '</span>') . '</td>'
                    . '<td>' . (isset($modoLabels[$r['modo']]) ? $modoLabels[$r['modo']] : htmlspecialchars($r['modo'])) . '</td>'
                    . '<td>' . ($r['modo'] === 'ampliar' && $r['dias_ampliados'] !== null ? (int) $r['dias_ampliados'] : '—') . '</td>'
                    . '<td class="text-right"><form method="post" action="' . $url . '" onsubmit="return confirm(\'' . addslashes($this->l('¿Eliminar esta regla?')) . '\');" style="display:inline">'
                    . '<input type="hidden" name="josra_exclusion_delete" value="' . (int) $r['id_exclusion'] . '">'
                    . '<button type="submit" class="btn btn-default btn-xs"><i class="icon-trash"></i> ' . $this->l('Eliminar') . '</button></form></td></tr>';
            }
            $html .= '</tbody></table>';
        }

        return $html . '</div>';
    }

    private function postProcessExclusionAdd()
    {
        $tipo = Tools::getValue('josra_exclusion_tipo', 'producto');
        if (!in_array($tipo, ['producto', 'categoria', 'fabricante', 'proveedor'], true)) {
            $tipo = 'producto';
        }
        $idObjeto = (int) Tools::getValue('josra_exclusion_id_objeto');
        $modo = Tools::getValue('josra_exclusion_modo', 'excluir');
        if (!in_array($modo, ['excluir', 'ampliar'], true)) {
            $modo = 'excluir';
        }
        $dias = (int) Tools::getValue('josra_exclusion_dias_ampliados');
        $base = (int) Configuration::get('JOSRA_DESIST_DIAS') ?: 14;

        if ($idObjeto <= 0) {
            return $this->displayError($this->l('Indica el ID del producto, categoría, fabricante o proveedor.'));
        }
        if ($this->getNombreObjeto($tipo, $idObjeto) === '') {
            return $this->displayError(sprintf($this->l('No existe ningún elemento de tipo "%s" con el ID %d.'), $tipo, $idObjeto));
        }
        if ($modo === 'ampliar' && $dias <= $base) {
            return $this->displayError(sprintf($this->l('Para ampliar el plazo indica más días que el plazo general (%d).'), $base));
        }

        // Una sola regla por elemento: la nueva sustituye a la anterior
        Db::getInstance()->delete('josra_desistimiento_exclusion', '`tipo` = \'' . pSQL($tipo) . '\' AND `id_objeto` = ' . $idObjeto);
        $ok = Db::getInstance()->insert('josra_desistimiento_exclusion', [
            'tipo'           => pSQL($tipo),
            'id_objeto'      => $idObjeto,
            'modo'           => pSQL($modo),
            'dias_ampliados' => $modo === 'ampliar' ? $dias : null,
            'date_add'       => date('Y-m-d H:i:s'),
        ], true);

        return $ok
            ? $this->displayConfirmation($this->l('Regla guardada.'))
            : $this->displayError($this->l('No se pudo guardar la regla: error de base de datos.') . ' ' . Db::getInstance()->getMsgError());
    }

    private function postProcessExclusionDelete()
    {
        $idExclusion = (int) Tools::getValue('josra_exclusion_delete');
        if ($idExclusion <= 0) {
            return $this->displayError($this->l('Regla no válida.'));
        }

        return Db::getInstance()->delete('josra_desistimiento_exclusion', 'id_exclusion = ' . $idExclusion)
            ? $this->displayConfirmation($this->l('Regla eliminada.'))
            : $this->displayError($this->l('No se pudo eliminar la regla: error de base de datos.'));
    }

    /* =========================================================
     *  ACCIONES SOBRE UNA SOLICITUD (back-office)
     * ========================================================= */

    private function getNombreEmpleado()
    {
        $e = $this->context->employee;

        return ($e && $e->id) ? trim($e->firstname . ' ' . $e->lastname) : $this->l('Sistema');
    }

    private function postProcessAccionSolicitud()
    {
        $id = (int) Tools::getValue('id_desistimiento');
        $accion = (string) Tools::getValue('josra_accion');
        $s = $this->getSolicitud($id);
        if (!$s) {
            return $this->displayError($this->l('La solicitud no existe.'));
        }

        $ahora = date('Y-m-d H:i:s');
        $quien = $this->getNombreEmpleado();
        $abierta = !in_array($s['estado'], self::ESTADOS_CERRADOS, true);

        switch ($accion) {
            case 'aprobar':
                if (!in_array($s['estado'], ['pendiente', 'retenido'], true)) {
                    return $this->displayError(sprintf($this->l('No se puede aprobar: la solicitud está "%s".'), $this->getEstadoLabel($s['estado'])));
                }
                Db::getInstance()->update('josra_desistimiento', ['estado' => 'aprobado', 'fecha_aprobado' => $ahora], 'id_desistimiento = ' . $id);
                $this->addAuditoria($id, sprintf($this->l('Aprobada por %s.'), $quien));
                $this->enviarCorreoDecision($id, 'desistimiento_aprobado', $this->l('Tu desistimiento ha sido aprobado'));

                return $this->displayConfirmation($this->l('Solicitud aprobada.') . (Configuration::get('JOSRA_DESIST_EMAIL_DECISION') ? ' ' . $this->l('Se ha avisado al cliente con las instrucciones de devolución.') : ''));

            case 'rechazar':
                if (!$abierta) {
                    return $this->displayError(sprintf($this->l('No se puede rechazar: la solicitud está "%s".'), $this->getEstadoLabel($s['estado'])));
                }
                $motivo = trim((string) Tools::getValue('josra_motivo_rechazo'));
                if ($motivo === '') {
                    return $this->displayError($this->l('Para rechazar hay que indicar el motivo: se envía al cliente.'));
                }
                Db::getInstance()->update('josra_desistimiento', [
                    'estado'          => 'rechazado',
                    'fecha_rechazado' => $ahora,
                    'fecha_procesado' => $ahora,
                    'motivo_rechazo'  => pSQL($motivo, true),
                ], 'id_desistimiento = ' . $id);
                $this->addAuditoria($id, sprintf($this->l('Rechazada por %s. Motivo: %s'), $quien, $motivo));
                $this->restaurarEstadoPedido((int) $s['id_order']);
                $this->enviarCorreoDecision($id, 'desistimiento_rechazado', $this->l('Tu solicitud de desistimiento ha sido rechazada'));

                return $this->displayConfirmation($this->l('Solicitud rechazada.'));

            case 'marcar_recibido':
                Db::getInstance()->update('josra_desistimiento', ['bienes_recibidos' => 1, 'fecha_recibido' => $ahora], 'id_desistimiento = ' . $id);
                $this->addAuditoria($id, sprintf($this->l('Producto recibido en la tienda (%s).'), $quien));

                return $this->displayConfirmation($this->l('Marcado como recibido.'));

            case 'marcar_reembolsado':
                if (!$abierta) {
                    return $this->displayError(sprintf($this->l('La solicitud ya está cerrada ("%s").'), $this->getEstadoLabel($s['estado'])));
                }
                Db::getInstance()->update('josra_desistimiento', [
                    'estado'            => 'completado',
                    'reembolsado'       => 1,
                    'fecha_reembolsado' => $ahora,
                    'fecha_procesado'   => $ahora,
                ], 'id_desistimiento = ' . $id);
                $this->addAuditoria($id, sprintf($this->l('Reembolso hecho, marcado por %s. Solicitud cerrada.'), $quien));
                $this->enviarCorreoDecision($id, 'desistimiento_reembolsado', $this->l('Hemos tramitado tu reembolso'));

                return $this->displayConfirmation($this->l('Marcada como reembolsada y cerrada.'));

            case 'nota':
                $nota = trim((string) Tools::getValue('josra_nota'));
                if ($nota === '') {
                    return $this->displayError($this->l('La nota está vacía.'));
                }
                $linea = '[' . date('d/m/Y H:i') . ' · ' . $quien . '] ' . $nota;
                Db::getInstance()->execute(
                    'UPDATE `' . _DB_PREFIX_ . 'josra_desistimiento`
                     SET `notas_internas` = TRIM(CONCAT(IFNULL(`notas_internas`, \'\'), \'\n\', \'' . pSQL($linea, true) . '\'))
                     WHERE `id_desistimiento` = ' . $id
                );

                return $this->displayConfirmation($this->l('Nota guardada.'));

            case 'reenviar_acuse':
                if ($this->enviarAcuse($id)) {
                    $this->addAuditoria($id, sprintf($this->l('Acuse de recibo reenviado al cliente (%s).'), $quien));

                    return $this->displayConfirmation(sprintf($this->l('Acuse reenviado a %s.'), $s['email']));
                }

                return $this->displayError($this->l('No se pudo enviar el correo: revisa la configuración de correo de PrestaShop (Parámetros avanzados > Email).'));

            default:
                return $this->displayError($this->l('Acción no reconocida.'));
        }
    }

    /* =========================================================
     *  HOOKS FRONT
     * ========================================================= */

    public function hookDisplayHeader($params)
    {
        $this->context->controller->addCSS($this->_path . 'views/css/josradesistimiento.css');
        $this->context->controller->addJS($this->_path . 'views/js/josradesistimiento.js');
    }

    public function hookDisplayFooter($params)
    {
        return Configuration::get('JOSRA_DESIST_FOOTER_POSICION') === 'footer' ? $this->renderBoton('footer') : '';
    }

    public function hookDisplayFooterBefore($params)
    {
        return Configuration::get('JOSRA_DESIST_FOOTER_POSICION') === 'before' ? $this->renderBoton('footer') : '';
    }

    public function hookDisplayFooterAfter($params)
    {
        return Configuration::get('JOSRA_DESIST_FOOTER_POSICION') === 'after' ? $this->renderBoton('footer') : '';
    }

    /**
     * Aviso en el paso de pago. El JS lo coloca justo encima de la casilla
     * "Acepto las condiciones"; si el tema no la tiene, se queda arriba del paso.
     */
    public function hookDisplayPaymentTop($params)
    {
        if (!Configuration::get('JOSRA_DESIST_AVISO_CHECKOUT')) {
            return '';
        }
        $this->context->smarty->assign([
            'josra_dias'         => max(14, (int) Configuration::get('JOSRA_DESIST_DIAS')),
            'josra_texto_gastos' => $this->getTextoGastos(),
            'josra_url_politica' => $this->getUrlPolitica(),
        ]);

        return $this->display(__FILE__, 'views/templates/hook/aviso_checkout.tpl');
    }

    /** Frase sobre quién paga la devolución, igual en todos los sitios */
    public function getTextoGastos()
    {
        return Configuration::get('JOSRA_DESIST_GASTOS_DEVOLUCION') === 'comercio'
            ? $this->l('Si desistes, los gastos de devolución los paga la tienda.')
            : $this->l('Si desistes, los gastos directos de devolución corren de tu cuenta.');
    }

    public function hookDisplayProductAdditionalInfo($params)
    {
        return $this->renderBloqueProducto($params, 'additional');
    }

    /** Alias antiguo de 1.7: se deja vacío para no duplicar el aviso */
    public function hookDisplayProductButtons($params)
    {
        return '';
    }

    public function hookDisplayReassurance($params)
    {
        // displayReassurance también sale en el carrito y el pedido: solo en la ficha
        if (!isset($this->context->controller->php_self) || $this->context->controller->php_self !== 'product') {
            return '';
        }

        return $this->renderBloqueProducto($params, 'reassurance');
    }

    public function hookDisplayFooterProduct($params)
    {
        return $this->renderBloqueProducto($params, 'footer');
    }

    /** Pestaña propia en la ficha de producto */
    public function hookDisplayProductExtraContent($params)
    {
        if (Configuration::get('JOSRA_DESIST_BLOQUE_POSICION') !== 'tab'
            || !class_exists('PrestaShop\PrestaShop\Core\Product\ProductExtraContent')) {
            return [];
        }
        $html = $this->renderBloqueProducto($params, 'tab');
        if ($html === '') {
            return [];
        }
        $tab = new PrestaShop\PrestaShop\Core\Product\ProductExtraContent();
        $tab->setTitle($this->l('Derecho de desistimiento'))->setContent($html);

        return [$tab];
    }

    public function getPosicionesBloque()
    {
        return [
            'none'        => $this->l('No mostrar'),
            'additional'  => $this->l('Debajo del botón "Añadir al carrito" (displayProductAdditionalInfo)'),
            'reassurance' => $this->l('En el bloque de garantías (displayReassurance)'),
            'footer'      => $this->l('Al final de la ficha, debajo de la descripción (displayFooterProduct)'),
            'tab'         => $this->l('En una pestaña propia junto a Descripción (displayProductExtraContent)'),
        ];
    }

    public function getTextoBloquePorDefecto()
    {
        return 'En las compras de productos con derecho de desistimiento dispones de {dias} días naturales desde el día siguiente a la recepción. Si un mismo pedido se entrega por partes, el plazo cuenta desde la última entrega.';
    }

    /** URL de la política: página CMS elegida o, si no, la URL configurada */
    public function getUrlPolitica()
    {
        $idCms = (int) Configuration::get('JOSRA_DESIST_POLITICA_CMS');
        if ($idCms) {
            $cms = new CMS($idCms, (int) $this->context->language->id);
            if (Validate::isLoadedObject($cms)) {
                return $this->context->link->getCMSLink($cms);
            }
        }

        return (string) Configuration::get('JOSRA_DESIST_POLITICA_URL');
    }

    /**
     * Aviso de desistimiento en la ficha de producto, en la posición elegida.
     * Dice si el producto está exento o tiene el plazo ampliado.
     */
    private function renderBloqueProducto($params, $posicion)
    {
        if (Configuration::get('JOSRA_DESIST_BLOQUE_POSICION') !== $posicion) {
            return '';
        }

        $idProduct = 0;
        if (isset($params['product'])) {
            $p = $params['product'];
            $idProduct = is_array($p) ? (int) (isset($p['id_product']) ? $p['id_product'] : 0)
                : (is_object($p) ? (int) (isset($p->id_product) ? $p->id_product : (isset($p->id) ? $p->id : 0)) : 0);
            if (!$idProduct && is_object($p) && $p instanceof ArrayAccess && isset($p['id_product'])) {
                $idProduct = (int) $p['id_product'];
            }
        }
        if (!$idProduct) {
            $idProduct = (int) Tools::getValue('id_product');
        }

        $base = max(14, (int) Configuration::get('JOSRA_DESIST_DIAS'));
        $dias = $base;
        $exento = false;
        if ($idProduct) {
            $product = new Product($idProduct);
            if (Validate::isLoadedObject($product)) {
                $regla = $this->buscarReglaProducto([
                    'product_id'          => $idProduct,
                    'id_category_default' => (int) $product->id_category_default,
                    'id_manufacturer'     => (int) $product->id_manufacturer,
                    'id_supplier'         => (int) $product->id_supplier,
                ], $this->getReglasExclusion());
                if ($regla && $regla['modo'] === 'excluir') {
                    $exento = true;
                } elseif ($regla && $regla['modo'] === 'ampliar') {
                    $dias = max($base, (int) $regla['dias_ampliados']);
                }
            }
        }

        $idLang = (int) $this->context->language->id;
        $texto = (string) Configuration::get('JOSRA_DESIST_BLOQUE_TEXTO_' . $idLang);
        if ($texto === '') {
            $texto = $this->getTextoBloquePorDefecto();
        }

        $this->context->smarty->assign([
            'josra_bloque_texto'    => str_replace('{dias}', (string) $dias, $texto),
            'josra_bloque_exento'   => $exento,
            'josra_bloque_dias'     => $dias,
            'josra_bloque_ampliado' => $dias > $base,
            'josra_bloque_posicion' => $posicion,
            'josra_texto_gastos'    => $this->getTextoGastos(),
            'josra_url_politica'    => $this->getUrlPolitica(),
            'josra_url_desistir'    => $this->context->link->getModuleLink($this->name, 'desistir', [], true),
            'josra_url_modelo'      => $this->context->link->getModuleLink($this->name, 'desistir', ['action' => 'modelo'], true),
            'josra_texto_boton'     => Configuration::get('JOSRA_DESIST_TEXTO_BOTON') ?: 'Desistir del contrato aquí',
        ]);

        return $this->display(__FILE__, 'views/templates/hook/bloque_producto.tpl');
    }

    /**
     * Añade la información de desistimiento al correo de confirmación del pedido
     * (art. 8.7 Directiva 2011/83/UE: confirmación en soporte duradero).
     */
    public function hookActionEmailAddAfterContent($params)
    {
        if (!Configuration::get('JOSRA_DESIST_EMAIL_PEDIDO') || !isset($params['template']) || $params['template'] !== 'order_conf') {
            return;
        }
        $idLang = isset($params['id_lang']) ? (int) $params['id_lang'] : (int) Configuration::get('PS_LANG_DEFAULT');
        $dias = max(14, (int) Configuration::get('JOSRA_DESIST_DIAS'));
        $urlDesistir = $this->context->link->getModuleLink($this->name, 'desistir', [], true, $idLang);
        $urlModelo = $this->context->link->getModuleLink($this->name, 'desistir', ['action' => 'modelo'], true, $idLang);
        $urlPolitica = $this->getUrlPolitica();

        $texto = sprintf($this->l('Tienes %d días naturales, contados desde el día siguiente a recibir el pedido, para desistir de la compra sin dar explicaciones. Puedes hacerlo con el botón "Desistir del contrato aquí" de nuestra web, enviándonos el formulario de desistimiento o con cualquier otra declaración clara.'), $dias);
        $gastos = $this->getTextoGastos();

        // Centrado y con el mismo ancho (600 px) que las plantillas de PrestaShop
        $html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td align="center" style="padding:20px 10px">'
            . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px"><tr>'
            . '<td align="left" style="padding:16px 20px;background:#ffffff;border:1px solid #e5e5e5;border-left:4px solid #1a6b5a;font-family:Arial,sans-serif;font-size:13px;line-height:1.5;color:#333333">'
            . '<strong style="color:#1a6b5a;font-size:14px">' . htmlspecialchars($this->l('Derecho de desistimiento')) . '</strong><br>'
            . htmlspecialchars($texto) . ' ' . htmlspecialchars($gastos) . '<br>'
            . '<a href="' . htmlspecialchars($urlDesistir) . '">' . htmlspecialchars(Configuration::get('JOSRA_DESIST_TEXTO_BOTON') ?: 'Desistir del contrato aquí') . '</a>'
            . ' · <a href="' . htmlspecialchars($urlModelo) . '">' . htmlspecialchars($this->l('Formulario de desistimiento')) . '</a>'
            . ($urlPolitica !== '' ? ' · <a href="' . htmlspecialchars($urlPolitica) . '">' . htmlspecialchars($this->l('Política de devoluciones')) . '</a>' : '')
            . '</td></tr></table></td></tr></table>';
        $txt = "\n\n" . $this->l('Derecho de desistimiento') . "\n" . $texto . ' ' . $gastos . "\n"
            . $urlDesistir . "\n" . $this->l('Formulario de desistimiento') . ': ' . $urlModelo . "\n"
            . ($urlPolitica !== '' ? $this->l('Política de devoluciones') . ': ' . $urlPolitica . "\n" : '');

        if (isset($params['template_html'])) {
            $pos = strripos($params['template_html'], '</body>');
            $params['template_html'] = $pos !== false
                ? substr($params['template_html'], 0, $pos) . $html . substr($params['template_html'], $pos)
                : $params['template_html'] . $html;
        }
        if (isset($params['template_txt'])) {
            $params['template_txt'] .= $txt;
        }
    }

    /* =========================================================
     *  FORMULARIO MODELO DE DESISTIMIENTO (Anexo I.B)
     * ========================================================= */

    /** Texto del formulario modelo con los datos de la tienda */
    public function getDatosModelo()
    {
        $direccion = trim(implode(', ', array_filter([
            Configuration::get('PS_SHOP_ADDR1'),
            Configuration::get('PS_SHOP_ADDR2'),
            trim(Configuration::get('PS_SHOP_CODE') . ' ' . Configuration::get('PS_SHOP_CITY')),
        ])));

        return [
            'tienda'    => (string) Configuration::get('PS_SHOP_NAME'),
            'direccion' => $direccion,
            'email'     => (string) Configuration::get('PS_SHOP_EMAIL'),
        ];
    }

    /**
     * Formulario modelo de desistimiento (Anexo I.B) en PDF con campos
     * rellenables: se puede completar en el ordenador o imprimir.
     */
    public function generarPdfModelo()
    {
        if (!class_exists('TCPDF')) {
            return null;
        }
        $d = $this->getDatosModelo();

        try {
            $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
            $pdf->SetCreator($d['tienda']);
            $pdf->SetAuthor($d['tienda']);
            $pdf->SetTitle($this->l('Formulario de desistimiento'));
            $pdf->setPrintHeader(false);
            $pdf->setPrintFooter(false);
            $pdf->SetMargins(18, 16, 18);
            $pdf->SetAutoPageBreak(false);
            $pdf->AddPage();

            $verde = [26, 107, 90];
            $gris = [110, 110, 110];
            $ancho = 174;
            $pdf->setFormDefaultProp([
                'lineWidth'   => 0.5,
                'borderStyle' => 'solid',
                'fillColor'   => [246, 249, 248],
                'strokeColor' => [170, 190, 184],
            ]);

            // ---- Cabecera ----
            $pdf->SetFillColor($verde[0], $verde[1], $verde[2]);
            $pdf->Rect(0, 0, 210, 30, 'F');
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFont('dejavusans', 'B', 18);
            $pdf->SetXY(18, 8);
            $pdf->Cell($ancho, 9, $this->l('Formulario de desistimiento'), 0, 1, 'L');
            $pdf->SetFont('dejavusans', '', 9);
            $pdf->SetX(18);
            $pdf->Cell($ancho, 6, $this->l('Modelo del Anexo I, letra B, de la Directiva 2011/83/UE'), 0, 1, 'L');

            // ---- Destinatario ----
            $pdf->SetTextColor(40, 40, 40);
            $pdf->SetXY(18, 38);
            $pdf->SetFont('dejavusans', 'B', 9);
            $pdf->SetTextColor($gris[0], $gris[1], $gris[2]);
            $pdf->Cell($ancho, 5, Tools::strtoupper($this->l('A la atención de')), 0, 1);
            $pdf->SetTextColor(40, 40, 40);
            $pdf->SetFont('dejavusans', 'B', 12);
            $pdf->SetX(18);
            $pdf->Cell($ancho, 6, $d['tienda'], 0, 1);
            $pdf->SetFont('dejavusans', '', 10);
            if ($d['direccion'] !== '') {
                $pdf->SetX(18);
                $pdf->Cell($ancho, 5, $d['direccion'], 0, 1);
            }
            if ($d['email'] !== '') {
                $pdf->SetX(18);
                $pdf->Cell($ancho, 5, $d['email'], 0, 1);
            }

            $pdf->SetY($pdf->GetY() + 4);
            $pdf->SetFont('dejavusans', 'I', 9);
            $pdf->SetTextColor($gris[0], $gris[1], $gris[2]);
            $pdf->MultiCell($ancho, 5, $this->l('Rellena este formulario solo si quieres desistir del contrato. Puedes completarlo en el ordenador y enviarlo por email, o imprimirlo y enviarlo por correo postal.'), 0, 'L');
            $pdf->SetTextColor(40, 40, 40);

            // Etiqueta + campo
            $campo = function ($etiqueta, $nombre, $x, $y, $w, $h, $multilinea = false) use ($pdf) {
                $pdf->SetFont('dejavusans', 'B', 8);
                $pdf->SetTextColor(90, 90, 90);
                $pdf->SetXY($x, $y);
                $pdf->Cell($w, 4, $etiqueta, 0, 0, 'L');
                $pdf->SetTextColor(40, 40, 40);
                $pdf->SetFont('dejavusans', '', 10);
                // Recuadro visible (también al imprimir) y campo rellenable encima
                $pdf->SetDrawColor(170, 190, 184);
                $pdf->SetFillColor(246, 249, 248);
                $pdf->RoundedRect($x, $y + 4.5, $w, $h, 1.2, '1111', 'DF');
                $pdf->TextField($nombre, $w, $h, ['multiline' => $multilinea, 'lineWidth' => 0, 'fillColor' => [246, 249, 248]], [], $x, $y + 4.5);
            };

            // ---- Declaración ----
            $y = $pdf->GetY() + 5;
            $pdf->SetFont('dejavusans', '', 10);
            $pdf->SetXY(18, $y);
            $pdf->MultiCell($ancho, 5, $this->l('Por la presente le comunico/comunicamos (*) que desisto de mi/desistimos de nuestro (*) contrato de venta del siguiente bien/prestación del siguiente servicio (*):'), 0, 'L');
            $y = $pdf->GetY() + 1;
            $pdf->SetDrawColor(170, 190, 184);
            $pdf->SetFillColor(246, 249, 248);
            $pdf->RoundedRect(18, $y, $ancho, 28, 1.2, '1111', 'DF');
            $pdf->TextField('productos', $ancho, 28, ['multiline' => true, 'lineWidth' => 0, 'fillColor' => [246, 249, 248]], [], 18, $y);
            $y += 33;

            $col = ($ancho - 8) / 3;
            $campo($this->l('Nº de pedido'), 'pedido', 18, $y, $col, 8);
            $campo($this->l('Pedido el (*)'), 'fecha_pedido', 18 + $col + 4, $y, $col, 8);
            $campo($this->l('Recibido el (*)'), 'fecha_recepcion', 18 + 2 * ($col + 4), $y, $col, 8);
            $y += 18;

            $campo($this->l('Nombre del consumidor o de los consumidores'), 'nombre', 18, $y, $ancho, 8);
            $y += 18;
            $campo($this->l('Domicilio del consumidor o de los consumidores'), 'domicilio', 18, $y, $ancho, 16, true);
            $y += 26;
            $campo($this->l('Email (para enviarte el acuse de recibo)'), 'email', 18, $y, $ancho, 8);
            $y += 18;

            $mitad = ($ancho - 6) / 2;
            $campo($this->l('Firma (solo si lo presentas en papel)'), 'firma', 18, $y, $mitad, 22, true);
            $campo($this->l('Fecha'), 'fecha', 18 + $mitad + 6, $y, $mitad, 8);
            $y += 32;

            // ---- Notas ----
            $pdf->SetDrawColor(220, 220, 220);
            $pdf->Line(18, $y, 18 + $ancho, $y);
            $pdf->SetXY(18, $y + 3);
            $pdf->SetFont('dejavusans', '', 8);
            $pdf->SetTextColor($gris[0], $gris[1], $gris[2]);
            $pdf->MultiCell($ancho, 4, '(*) ' . $this->l('Táchese lo que no proceda.'), 0, 'L');
            $pdf->SetX(18);
            $pdf->MultiCell($ancho, 4, sprintf($this->l('No es obligatorio usar este formulario: también puedes desistir con el botón "%s" de nuestra web o con cualquier otra declaración clara. Tienes %d días naturales desde el día siguiente a recibir el pedido.'), Configuration::get('JOSRA_DESIST_TEXTO_BOTON') ?: 'Desistir del contrato aquí', max(14, (int) Configuration::get('JOSRA_DESIST_DIAS'))), 0, 'L');

            return $pdf->Output('formulario_desistimiento.pdf', 'S');
        } catch (Exception $e) {
            return null;
        }
    }

    public function hookDisplayCustomerAccount($params)
    {
        if (!Configuration::get('JOSRA_DESIST_ACCOUNT')) {
            return '';
        }

        return $this->renderBoton('cuenta');
    }

    public function hookDisplayOrderDetail($params)
    {
        if (!Configuration::get('JOSRA_DESIST_ACCOUNT')) {
            return '';
        }
        $order = isset($params['order']) ? $params['order'] : null;

        return $this->renderBoton('pedido', $order);
    }

    /**
     * Cierra la solicitud abierta cuando el pedido pasa a uno de los estados
     * configurados como "reembolsado" (por ID, no por nombre).
     */
    public function hookActionOrderStatusPostUpdate($params)
    {
        $newOrderStatus = isset($params['newOrderStatus']) ? $params['newOrderStatus'] : null;
        $idOrder = isset($params['id_order']) ? (int) $params['id_order'] : 0;
        if (!$idOrder || !$newOrderStatus || !Validate::isLoadedObject($newOrderStatus)) {
            return;
        }

        $estadosReembolso = $this->idsConfig('JOSRA_DESIST_ESTADOS_REEMBOLSO');
        if (!in_array((int) $newOrderStatus->id, $estadosReembolso, true)) {
            return;
        }

        $abiertas = Db::getInstance()->executeS(
            'SELECT `id_desistimiento` FROM `' . _DB_PREFIX_ . 'josra_desistimiento`
             WHERE `id_order` = ' . $idOrder . '
             AND `estado` NOT IN (\'' . implode('\',\'', self::ESTADOS_CERRADOS) . '\')'
        );
        foreach ($abiertas ?: [] as $s) {
            Db::getInstance()->update('josra_desistimiento', [
                'estado'            => 'completado',
                'reembolsado'       => 1,
                'fecha_reembolsado' => date('Y-m-d H:i:s'),
                'fecha_procesado'   => date('Y-m-d H:i:s'),
            ], 'id_desistimiento = ' . (int) $s['id_desistimiento']);
            $this->addAuditoria((int) $s['id_desistimiento'], sprintf($this->l('Pedido pasado a "%s": solicitud cerrada como reembolsada.'), is_array($newOrderStatus->name) ? reset($newOrderStatus->name) : $newOrderStatus->name));
        }
    }

    /* =========================================================
     *  HOOKS BACKOFFICE — panel en el pedido
     * ========================================================= */

    public function hookDisplayAdminOrderMainBottom($params)
    {
        return $this->renderAdminOrderPanel($params);
    }

    public function hookDisplayAdminOrder($params)
    {
        if (version_compare(_PS_VERSION_, '1.7.7.0', '>=')) {
            return '';
        }

        return $this->renderAdminOrderPanel($params);
    }

    private function renderAdminOrderPanel($params)
    {
        $idOrder = isset($params['id_order']) ? (int) $params['id_order'] : 0;
        if (!$idOrder) {
            return '';
        }
        $order = new Order($idOrder);
        if (!Validate::isLoadedObject($order)) {
            return '';
        }

        $solicitudes = Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'josra_desistimiento` WHERE `id_order` = ' . $idOrder . ' ORDER BY `fecha_solicitud` DESC'
        ) ?: [];
        $entrega = $this->getFechaEntregaPedido($order);
        $manual = Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'josra_desistimiento_entrega` WHERE `id_order` = ' . $idOrder);
        $nombresEntregado = [];
        foreach ($this->idsConfig('JOSRA_DESIST_ESTADOS_ENTREGADO') as $idEstado) {
            $os = new OrderState($idEstado, (int) $this->context->language->id);
            if (Validate::isLoadedObject($os)) {
                $nombresEntregado[] = $os->name;
            }
        }
        $finPlazo = 0;
        $unidades = 0;
        $elegible = $this->esPedidoElegible($order);
        if ($elegible['elegible']) {
            foreach ($this->getLineasPedido($order) as $l) {
                $unidades += $l['disponibles'];
                $finPlazo = max($finPlazo, (int) $l['fin_ts']);
            }
        }

        $html = '<div class="card mt-2 panel" id="josra-panel-desistimiento">'
            . '<div class="card-header panel-heading"><h3 class="card-header-title" style="margin:0;font-size:inherit"><i class="material-icons" style="font-size:18px;vertical-align:middle">undo</i> ' . $this->l('Desistimiento') . '</h3></div>'
            . '<div class="card-body">';

        if (empty($solicitudes)) {
            $html .= '<p>' . $this->l('Este pedido no tiene solicitudes de desistimiento.') . '</p>';
        } else {
            $html .= '<table class="table"><thead><tr><th>Nº</th><th>' . $this->l('Fecha') . '</th><th>' . $this->l('Motivo') . '</th><th>' . $this->l('Estado') . '</th><th>' . $this->l('Reembolsar antes de') . '</th><th></th></tr></thead><tbody>';
            foreach ($solicitudes as $s) {
                $html .= '<tr><td>#JOSRA-' . (int) $s['id_desistimiento'] . '</td>'
                    . '<td>' . $this->formatearFecha($s['fecha_solicitud']) . '</td>'
                    . '<td>' . htmlspecialchars($this->getMotivoLabel($s['motivo'])) . '</td>'
                    . '<td>' . $this->renderEstadoLista($s['estado'], $s) . '</td>'
                    . '<td>' . $this->renderPlazoLista($s['fecha_limite'], $s) . '</td>'
                    . '<td class="text-right"><a class="btn btn-default btn-sm" href="' . htmlspecialchars($this->getAdminUrl(['josra_ver' => 1, 'id_desistimiento' => (int) $s['id_desistimiento']])) . '">' . $this->l('Gestionar') . '</a></td></tr>';
            }
            $html .= '</tbody></table>';
        }

        // ---- Entrega y plazo ----
        if ($entrega['ts'] === null) {
            $estadoEntrega = '<span class="label label-warning badge badge-warning">' . $this->l('Sin entregar') . '</span> '
                . ($nombresEntregado
                    ? sprintf($this->l('El plazo empezará cuando el pedido pase a: %s, o cuando indiques abajo la fecha de entrega.'), htmlspecialchars(implode(', ', $nombresEntregado)))
                    : '<span class="text-danger">' . $this->l('No hay ningún estado marcado como "entregado" en la configuración del módulo (pestaña Plazos y reembolso).') . '</span>');
        } else {
            $estadoEntrega = '<span class="label label-success badge badge-success">' . $this->l('Entregado') . '</span> '
                . date('d/m/Y', $entrega['ts']) . ' — '
                . ($entrega['origen'] === 'manual'
                    ? sprintf($this->l('fecha indicada a mano por %s'), htmlspecialchars($manual['empleado']))
                    : $this->l('según el estado del pedido'));
        }
        $plazo = !$elegible['elegible']
            ? htmlspecialchars($elegible['motivo'])
            : ($unidades === 0
                ? $this->l('No le queda nada que devolver (fuera de plazo, exento o ya solicitado).')
                : ($finPlazo
                    ? sprintf($this->l('Puede desistir hasta el %s (%d unidades).'), date('d/m/Y', $finPlazo), $unidades)
                    : sprintf($this->l('Puede desistir ya; el plazo empieza al entregarse (%d unidades).'), $unidades)));

        $html .= '<hr><p><strong>' . $this->l('Entrega') . ':</strong> ' . $estadoEntrega . '<br>'
            . '<strong>' . $this->l('Desistimiento') . ':</strong> ' . $plazo . '</p>'
            . '<form method="post" action="' . htmlspecialchars($this->getAdminUrl()) . '" class="form-inline">'
            . '<input type="hidden" name="id_order" value="' . $idOrder . '">'
            . '<div class="form-group"><label>' . $this->l('Fecha real de entrega') . '</label> '
            . '<input type="date" name="josra_fecha_entrega" class="form-control" value="' . ($manual ? date('Y-m-d', strtotime($manual['fecha_entrega'])) : '') . '" max="' . date('Y-m-d') . '"></div> '
            . '<button type="submit" name="josra_guardar_entrega" value="1" class="btn btn-default btn-outline-secondary">' . $this->l('Guardar') . '</button> '
            . '<button type="submit" name="josra_guardar_entrega" value="hoy" class="btn btn-default btn-outline-secondary">' . $this->l('Entregado hoy') . '</button><br>'
            . '<small class="text-muted">' . $this->l('Úsalo si el cliente lo recibió otro día distinto al cambio de estado, o si tu tienda no usa un estado de entregado. Vacío + Guardar vuelve a la fecha automática.') . '</small>'
            . '</form>';

        return $html . '</div></div>';
    }

    /**
     * Guarda la fecha real de entrega desde el panel del pedido y vuelve a él.
     */
    private function postProcessFechaEntrega()
    {
        $idOrder = (int) Tools::getValue('id_order');
        $fecha = Tools::getValue('josra_guardar_entrega') === 'hoy' ? date('Y-m-d') : trim((string) Tools::getValue('josra_fecha_entrega'));
        if ($idOrder) {
            if ($fecha === '') {
                Db::getInstance()->delete('josra_desistimiento_entrega', 'id_order = ' . $idOrder);
            } elseif (Validate::isDate($fecha) && strtotime($fecha) <= time()) {
                Db::getInstance()->execute(
                    'REPLACE INTO `' . _DB_PREFIX_ . 'josra_desistimiento_entrega` (`id_order`, `fecha_entrega`, `empleado`, `date_upd`)
                     VALUES (' . $idOrder . ', \'' . pSQL(date('Y-m-d 00:00:00', strtotime($fecha))) . '\', \'' . pSQL($this->getNombreEmpleado()) . '\', NOW())'
                );
            }
        }

        $volver = isset($_SERVER['HTTP_REFERER']) ? (string) $_SERVER['HTTP_REFERER'] : '';
        if ($volver !== '' && parse_url($volver, PHP_URL_HOST) === Tools::getHttpHost(false, false, true)) {
            Tools::redirectAdmin($volver);
        }
        Tools::redirectAdmin($this->getAdminUrl());
    }

    /* =========================================================
     *  BOTÓN FRONT
     * ========================================================= */

    private function renderBoton($contexto = 'footer', $order = null)
    {
        $textoBoton = Configuration::get('JOSRA_DESIST_TEXTO_BOTON') ?: 'Desistir del contrato aquí';
        $colorBoton = Configuration::get('JOSRA_DESIST_COLOR_BOTON') ?: '#e74c3c';
        $dias       = (int) Configuration::get('JOSRA_DESIST_DIAS') ?: 14;

        $referencia = ($order && isset($order->reference)) ? $order->reference : '';
        $params = $referencia !== '' ? ['josra_referencia' => $referencia] : [];

        // En el detalle del pedido: solo si queda algo que devolver y hasta cuándo
        $plazoPedido = '';
        $puedeDesistir = true;
        if ($contexto === 'pedido' && $order && Validate::isLoadedObject($order)) {
            $elegible = $this->esPedidoElegible($order);
            $lineas = $elegible['elegible'] ? $this->getLineasPedido($order) : [];
            $puedeDesistir = false;
            $fin = 0;
            foreach ($lineas as $l) {
                if ($l['disponibles'] > 0) {
                    $puedeDesistir = true;
                    $fin = max($fin, (int) $l['fin_ts']);
                }
            }
            if ($puedeDesistir && $fin > 0) {
                $plazoPedido = date('d/m/Y', $fin);
            }
        }

        $this->context->smarty->assign([
            'josra_puede_desistir'  => $puedeDesistir,
            'josra_plazo_pedido'    => $plazoPedido,
            'josra_url_desistir'    => $this->context->link->getModuleLink($this->name, 'desistir', $params, true),
            'josra_url_seguimiento' => $this->context->link->getModuleLink($this->name, 'seguimiento', [], true),
            'josra_texto_boton'     => $textoBoton,
            'josra_color_boton'     => $colorBoton,
            'josra_contexto'        => $contexto,
            'josra_dias'            => $dias,
            'josra_referencia'      => $referencia,
            'josra_tiene_solicitud' => $order && isset($order->id) ? (bool) Db::getInstance()->getValue(
                'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'josra_desistimiento` WHERE `id_order` = ' . (int) $order->id
            ) : false,
        ]);

        return $this->display(__FILE__, 'views/templates/front/boton.tpl');
    }

    /* =========================================================
     *  ESTADO DEL PEDIDO
     * ========================================================= */

    public function marcarPedidoEnDesistimiento(Order $order, $idDesistimiento)
    {
        $idEstado = (int) Configuration::get(self::ESTADO_CONFIG_KEY);
        if (!$idEstado || !Validate::isLoadedObject($order)) {
            return false;
        }
        if ((int) $order->current_state === $idEstado) {
            return true;
        }

        $history = new OrderHistory();
        $history->id_order       = (int) $order->id;
        $history->id_order_state = $idEstado;
        $history->id_employee    = 0;
        $history->changeIdOrderState($idEstado, $order);
        $history->add();

        return true;
    }

    /**
     * Si el pedido sigue "En desistimiento" y ya no le queda ninguna solicitud
     * abierta (rechazo o cancelación), vuelve al estado que tenía antes.
     */
    public function restaurarEstadoPedido($idOrder)
    {
        $idEstado = (int) Configuration::get(self::ESTADO_CONFIG_KEY);
        $order = new Order((int) $idOrder);
        if (!$idEstado || !Validate::isLoadedObject($order) || (int) $order->current_state !== $idEstado) {
            return false;
        }
        $abiertas = (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'josra_desistimiento`
             WHERE `id_order` = ' . (int) $idOrder . ' AND `estado` NOT IN (\'' . implode('\',\'', self::ESTADOS_CERRADOS) . '\')'
        );
        if ($abiertas > 0) {
            return false;
        }
        $anterior = (int) Db::getInstance()->getValue(
            'SELECT `id_order_state` FROM `' . _DB_PREFIX_ . 'order_history`
             WHERE `id_order` = ' . (int) $idOrder . ' AND `id_order_state` != ' . $idEstado . '
             ORDER BY `date_add` DESC, `id_order_history` DESC'
        );
        if (!$anterior) {
            return false;
        }

        $history = new OrderHistory();
        $history->id_order       = (int) $order->id;
        $history->id_order_state = $anterior;
        $history->id_employee    = isset($this->context->employee->id) ? (int) $this->context->employee->id : 0;
        $history->changeIdOrderState($anterior, $order);

        return $history->add();
    }

    /* =========================================================
     *  AUDITORÍA
     * ========================================================= */

    public function addAuditoria($idDesistimiento, $texto)
    {
        $linea = '[' . date('d/m/Y H:i') . '] ' . $texto;
        Db::getInstance()->execute(
            'UPDATE `' . _DB_PREFIX_ . 'josra_desistimiento`
             SET `auditoria` = TRIM(CONCAT(IFNULL(`auditoria`, \'\'), \'\n\', \'' . pSQL($linea, true) . '\'))
             WHERE `id_desistimiento` = ' . (int) $idDesistimiento
        );
    }

    /* =========================================================
     *  CORREOS
     * ========================================================= */

    public function getEmailComercio($conRespaldo = false)
    {
        $email = (string) Configuration::get('JOSRA_DESIST_EMAIL_COPIA');
        if ($email !== '' && Validate::isEmail($email)) {
            return $email;
        }

        return $conRespaldo ? (string) Configuration::get('PS_SHOP_EMAIL') : '';
    }

    /**
     * Envía un correo del módulo. Si la plantilla no existe en el idioma pedido,
     * usa español y si no, inglés (así nunca falla por falta de traducción).
     */
    public function enviarCorreo($plantilla, $idLang, $asunto, array $vars, $to, $toName = null, $adjunto = null)
    {
        $dir = _PS_MODULE_DIR_ . $this->name . '/mails/';
        $lang = new Language((int) $idLang);
        if (!Validate::isLoadedObject($lang) || !file_exists($dir . $lang->iso_code . '/' . $plantilla . '.html')) {
            $idLang = 0;
            foreach (['es', 'en'] as $iso) {
                $id = (int) Language::getIdByIso($iso);
                if ($id && file_exists($dir . $iso . '/' . $plantilla . '.html')) {
                    $idLang = $id;
                    break;
                }
            }
            if (!$idLang) {
                return false;
            }
        }

        $shopName = Configuration::get('PS_SHOP_NAME');
        $vars = array_merge([
            '{shop_name}' => $shopName,
            '{shop_url}'  => Tools::getShopDomainSsl(true) . __PS_BASE_URI__,
        ], $vars);

        $remitente = (string) Configuration::get('JOSRA_DESIST_EMAIL_REMITENTE');
        $replyTo   = (string) Configuration::get('JOSRA_DESIST_EMAIL_REPLYTO');
        $fromEmail = ($remitente !== '' && Validate::isEmail($remitente)) ? $remitente : null;
        $fromName  = $fromEmail ? $shopName : null;
        $replyToEmail = ($replyTo !== '' && Validate::isEmail($replyTo)) ? $replyTo : null;

        return (bool) Mail::Send(
            (int) $idLang,
            $plantilla,
            $asunto,
            $vars,
            $to,
            $toName,
            $fromEmail,
            $fromName,
            $adjunto,
            null,
            $dir,
            false,
            null,
            null,
            $replyToEmail
        );
    }

    /**
     * Variables comunes de los correos de una solicitud.
     */
    public function getVarsCorreo(array $s, $idLang)
    {
        $h = function ($v) {
            return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        };
        $lineas = $this->getLineasSolicitud((int) $s['id_desistimiento']);
        $currency = null;
        if ((int) $s['id_order']) {
            $o = new Order((int) $s['id_order']);
            if (Validate::isLoadedObject($o)) {
                $currency = Currency::getCurrencyInstance((int) $o->id_currency);
            }
        }

        if (empty($lineas)) {
            $productosHtml = '<p>' . $h($this->l('Todo el pedido.')) . '</p>';
            $productosTxt = $this->l('Todo el pedido.');
        } else {
            $productosHtml = '<table cellpadding="6" style="border-collapse:collapse;width:100%"><tr style="background:#f2f2f2"><th align="left">' . $h($this->l('Producto')) . '</th><th align="center">' . $h($this->l('Unidades')) . '</th><th align="right">' . $h($this->l('Precio unidad')) . '</th></tr>';
            $productosTxt = '';
            foreach ($lineas as $l) {
                $precio = $this->formatearPrecio($l['precio_unitario'], $currency);
                $productosHtml .= '<tr style="border-bottom:1px solid #eee"><td>' . $h($l['nombre_producto']) . ($l['referencia_producto'] !== '' ? ' <small>(' . $h($l['referencia_producto']) . ')</small>' : '') . '</td><td align="center">' . (int) $l['cantidad'] . '</td><td align="right">' . $h($precio) . '</td></tr>';
                $productosTxt .= '- ' . (int) $l['cantidad'] . ' x ' . $l['nombre_producto'] . ' (' . $precio . ")\n";
            }
            $productosHtml .= '</table>';
        }

        $direccion = (string) Configuration::get('JOSRA_DESIST_DIRECCION_DEVOLUCION');

        // Valores en texto plano: el correo .txt usa las variables {x_txt}
        $plano = [
            'nombre'               => (string) $s['nombre'],
            'email'                => (string) $s['email'],
            'referencia'           => (string) $s['reference'],
            'motivo'               => $this->getMotivoLabel($s['motivo'], $idLang),
            'comentario'           => $s['comentario'] !== '' && $s['comentario'] !== null ? (string) $s['comentario'] : '—',
            'direccion_devolucion' => $direccion !== '' ? $direccion : $this->l('Te la indicaremos por correo.'),
            'gastos_devolucion'    => Configuration::get('JOSRA_DESIST_GASTOS_DEVOLUCION') === 'comercio'
                ? $this->l('Los paga la tienda.')
                : $this->l('Los pagas tú, salvo que te indiquemos otra cosa.'),
            'motivo_rechazo'       => (string) $s['motivo_rechazo'],
            'enlace_seguimiento'   => $this->getEnlaceSeguimiento($s),
        ];

        $vars = [
            '{id_desistimiento}' => (int) $s['id_desistimiento'],
            '{fecha}'            => $this->formatearFecha($s['fecha_solicitud']),
            '{fecha_limite}'     => $this->formatearFecha($s['fecha_limite'], false),
            '{productos_html}'   => $productosHtml,
            '{productos_txt}'    => $productosTxt,
            '{fotos}'            => count($this->getAdjuntosSolicitud((int) $s['id_desistimiento'])),
        ];
        foreach ($plano as $clave => $valor) {
            $vars['{' . $clave . '}'] = in_array($clave, ['comentario', 'direccion_devolucion', 'motivo_rechazo'], true)
                ? nl2br($h($valor))
                : $h($valor);
            $vars['{' . $clave . '_txt}'] = $valor;
        }

        return $vars;
    }

    public function getEnlaceSeguimiento(array $s)
    {
        return $this->context->link->getModuleLink($this->name, 'seguimiento', [
            'action' => 'ver',
            'id'     => (int) $s['id_desistimiento'],
            't'      => $s['token'],
        ], true);
    }

    private function getIdLangSolicitud(array $s)
    {
        if ((int) $s['id_order']) {
            $o = new Order((int) $s['id_order']);
            if (Validate::isLoadedObject($o) && $o->id_lang) {
                return (int) $o->id_lang;
            }
        }

        return (int) Configuration::get('PS_LANG_DEFAULT');
    }

    /** Acuse de recibo al cliente, con el PDF adjunto */
    public function enviarAcuse($idDesistimiento)
    {
        $s = $this->getSolicitud($idDesistimiento);
        if (!$s) {
            return false;
        }
        $idLang = $this->getIdLangSolicitud($s);
        $adjunto = null;
        $pdf = $this->generarPdfAcuseRecibo($idDesistimiento);
        if ($pdf !== null) {
            $adjunto = ['content' => $pdf, 'name' => 'acuse_desistimiento_' . (int) $idDesistimiento . '.pdf', 'mime' => 'application/pdf'];
        }

        return $this->enviarCorreo(
            'desistimiento_confirmacion',
            $idLang,
            sprintf($this->l('Acuse de recibo de tu desistimiento — pedido %s'), $s['reference']),
            $this->getVarsCorreo($s, $idLang),
            $s['email'],
            $s['nombre'],
            $adjunto
        );
    }

    /** Aviso al comercio de una solicitud nueva o cancelada */
    public function enviarAvisoComercio($idDesistimiento, $plantilla = 'desistimiento_aviso_comercio')
    {
        $s = $this->getSolicitud($idDesistimiento);
        $destino = $this->getEmailComercio(false);
        if (!$s || $destino === '') {
            return false;
        }
        $idLang = (int) Configuration::get('PS_LANG_DEFAULT');
        $asunto = $plantilla === 'desistimiento_cancelado'
            ? sprintf($this->l('[DESISTIMIENTO CANCELADO] Pedido %s'), $s['reference'])
            : sprintf($this->l('[DESISTIMIENTO] Pedido %s — #JOSRA-%d'), $s['reference'], (int) $s['id_desistimiento']);

        return $this->enviarCorreo($plantilla, $idLang, $asunto, $this->getVarsCorreo($s, $idLang), $destino, Configuration::get('PS_SHOP_NAME'));
    }

    private function enviarCorreoDecision($idDesistimiento, $plantilla, $asunto)
    {
        if (!Configuration::get('JOSRA_DESIST_EMAIL_DECISION')) {
            return false;
        }
        $s = $this->getSolicitud($idDesistimiento);
        if (!$s) {
            return false;
        }
        $idLang = $this->getIdLangSolicitud($s);
        $ok = $this->enviarCorreo($plantilla, $idLang, $asunto . ' — ' . $s['reference'], $this->getVarsCorreo($s, $idLang), $s['email'], $s['nombre']);
        $this->addAuditoria((int) $idDesistimiento, $ok
            ? sprintf($this->l('Correo "%s" enviado al cliente.'), $asunto)
            : sprintf($this->l('No se pudo enviar el correo "%s" al cliente.'), $asunto));

        return $ok;
    }

    /* =========================================================
     *  ACUSE DE RECIBO EN PDF
     * ========================================================= */

    public function generarPdfAcuseRecibo($idDesistimiento)
    {
        if (!class_exists('TCPDF')) {
            return null;
        }
        $s = $this->getSolicitud($idDesistimiento);
        if (!$s) {
            return null;
        }
        $h = function ($v) {
            return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        };
        $idLang = $this->getIdLangSolicitud($s);

        try {
            $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
            $pdf->SetCreator(Configuration::get('PS_SHOP_NAME'));
            $pdf->SetTitle($this->l('Acuse de recibo de desistimiento') . ' #JOSRA-' . (int) $idDesistimiento);
            $pdf->setPrintHeader(false);
            $pdf->setPrintFooter(false);
            $pdf->SetMargins(15, 15, 15);
            $pdf->SetAutoPageBreak(true, 15);
            $pdf->SetFont('dejavusans', '', 10);
            $pdf->AddPage();

            $html = '<h2>' . $h($this->l('Acuse de recibo de solicitud de desistimiento')) . '</h2>'
                . '<p><strong>' . $h(Configuration::get('PS_SHOP_NAME')) . '</strong><br>' . $h(Configuration::get('PS_SHOP_EMAIL')) . '</p><hr>'
                . '<table cellpadding="4">'
                . '<tr><td width="40%"><strong>' . $h($this->l('Número de solicitud')) . '</strong></td><td>#JOSRA-' . (int) $idDesistimiento . '</td></tr>'
                . '<tr><td><strong>' . $h($this->l('Fecha y hora de recepción')) . '</strong></td><td>' . $h($this->formatearFecha($s['fecha_solicitud'])) . '</td></tr>'
                . '<tr><td><strong>' . $h($this->l('Pedido')) . '</strong></td><td>' . $h($s['reference']) . '</td></tr>'
                . '<tr><td><strong>' . $h($this->l('Cliente')) . '</strong></td><td>' . $h($s['nombre']) . ' (' . $h($s['email']) . ')</td></tr>'
                . '<tr><td><strong>' . $h($this->l('Motivo (opcional)')) . '</strong></td><td>' . $h($this->getMotivoLabel($s['motivo'], $idLang)) . '</td></tr>'
                . '</table>';

            $lineas = $this->getLineasSolicitud($idDesistimiento);
            $html .= '<h4>' . $h($this->l('Productos')) . '</h4>';
            if (empty($lineas)) {
                $html .= '<p>' . $h($this->l('Todo el pedido.')) . '</p>';
            } else {
                $html .= '<table cellpadding="4" border="0.3"><tr style="background-color:#eeeeee"><th width="70%">' . $h($this->l('Producto')) . '</th><th width="30%" align="center">' . $h($this->l('Unidades')) . '</th></tr>';
                foreach ($lineas as $l) {
                    $html .= '<tr><td>' . $h($l['nombre_producto']) . ($l['referencia_producto'] !== '' ? ' (' . $h($l['referencia_producto']) . ')' : '') . '</td><td align="center">' . (int) $l['cantidad'] . '</td></tr>';
                }
                $html .= '</table>';
            }

            $direccion = (string) Configuration::get('JOSRA_DESIST_DIRECCION_DEVOLUCION');
            $html .= '<h4>' . $h($this->l('Devolución')) . '</h4>'
                . '<p>' . $h($this->l('Dirección de devolución')) . ': ' . ($direccion !== '' ? nl2br($h($direccion)) : $h($this->l('te la indicaremos por correo.'))) . '<br>'
                . $h($this->l('Gastos de devolución')) . ': ' . $h(Configuration::get('JOSRA_DESIST_GASTOS_DEVOLUCION') === 'comercio' ? $this->l('a cargo de la tienda') : $this->l('a cargo del cliente')) . '<br>'
                . $h($this->l('Tienes 14 días desde hoy para enviarnos los productos. Te reembolsaremos, como máximo, en 14 días desde la fecha de este acuse, con el mismo medio de pago; podemos esperar a recibir los productos o la prueba de su envío.')) . '</p>'
                . '<p style="font-size:8px;color:#777777">' . $h($this->l('Documento emitido automáticamente como acuse de recibo en soporte duradero, conforme al artículo 11 bis de la Directiva 2011/83/UE introducido por la Directiva (UE) 2023/2673.')) . '</p>';

            $pdf->writeHTML($html, true, false, true, false, '');

            return $pdf->Output('acuse_desistimiento_' . (int) $idDesistimiento . '.pdf', 'S');
        } catch (Exception $e) {
            return null;
        }
    }

    /** Envía el PDF al navegador y termina */
    public function servirPdf($idDesistimiento)
    {
        $pdf = $this->generarPdfAcuseRecibo($idDesistimiento);
        if ($pdf === null) {
            header('Content-Type: text/plain; charset=utf-8');
            echo $this->l('No se pudo generar el PDF: la librería TCPDF de PrestaShop no está disponible o la solicitud no existe.');
            exit;
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="acuse_desistimiento_' . (int) $idDesistimiento . '.pdf"');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
        exit;
    }

    /* =========================================================
     *  FOTOS ADJUNTAS
     * ========================================================= */

    public function getCarpetaAdjuntos()
    {
        return _PS_UPLOAD_DIR_ . $this->name . '/';
    }

    private function prepararCarpetaAdjuntos()
    {
        $dir = $this->getCarpetaAdjuntos();
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        if (is_dir($dir)) {
            if (!file_exists($dir . '.htaccess')) {
                @file_put_contents($dir . '.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n");
            }
            if (!file_exists($dir . 'index.php')) {
                @file_put_contents($dir . 'index.php', "<?php\nheader('Location: ../');\nexit;\n");
            }
        }
    }

    /**
     * Comprueba las fotos subidas en $_FILES[$campo]. Devuelve
     * ['errores' => [...], 'ficheros' => [[tmp, nombre, mime, tamano, ext], ...]].
     */
    public function validarAdjuntos($campo)
    {
        $res = ['errores' => [], 'ficheros' => []];
        if (!Configuration::get('JOSRA_DESIST_ADJUNTOS') || empty($_FILES[$campo]) || !is_array($_FILES[$campo]['name'])) {
            return $res;
        }

        $max = (int) Configuration::get('JOSRA_DESIST_ADJUNTOS_MAX') ?: 5;
        $maxBytes = ((int) Configuration::get('JOSRA_DESIST_ADJUNTOS_MB') ?: 5) * 1024 * 1024;
        $tipos = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
        $f = $_FILES[$campo];

        foreach ($f['name'] as $i => $nombre) {
            if ((int) $f['error'][$i] === UPLOAD_ERR_NO_FILE || $nombre === '') {
                continue;
            }
            if (count($res['ficheros']) >= $max) {
                $res['errores'][] = sprintf($this->l('Solo se admiten %d fotos; el resto no se ha guardado.'), $max);
                break;
            }
            if ((int) $f['error'][$i] === UPLOAD_ERR_INI_SIZE || (int) $f['error'][$i] === UPLOAD_ERR_FORM_SIZE || (int) $f['size'][$i] > $maxBytes) {
                $res['errores'][] = sprintf($this->l('La foto "%s" pesa demasiado (máximo %d MB).'), $nombre, $maxBytes / 1048576);
                continue;
            }
            if ((int) $f['error'][$i] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'][$i])) {
                $res['errores'][] = sprintf($this->l('La foto "%s" no se ha recibido bien. Vuelve a intentarlo.'), $nombre);
                continue;
            }
            $info = @getimagesize($f['tmp_name'][$i]);
            $mime = $info && isset($info['mime']) ? $info['mime'] : '';
            if (!isset($tipos[$mime])) {
                $res['errores'][] = sprintf($this->l('"%s" no es una imagen JPG, PNG, WEBP o GIF.'), $nombre);
                continue;
            }
            $res['ficheros'][] = [
                'tmp'    => $f['tmp_name'][$i],
                'nombre' => Tools::substr(basename($nombre), 0, 200),
                'mime'   => $mime,
                'tamano' => (int) $f['size'][$i],
                'ext'    => $tipos[$mime],
            ];
        }

        return $res;
    }

    public function guardarAdjuntos($idDesistimiento, array $ficheros)
    {
        $this->prepararCarpetaAdjuntos();
        $dir = $this->getCarpetaAdjuntos();
        $guardados = 0;
        foreach ($ficheros as $f) {
            $nombreFichero = (int) $idDesistimiento . '_' . Tools::passwdGen(16) . '.' . $f['ext'];
            if (@move_uploaded_file($f['tmp'], $dir . $nombreFichero)) {
                Db::getInstance()->insert('josra_desistimiento_adjunto', [
                    'id_desistimiento' => (int) $idDesistimiento,
                    'fichero'          => pSQL($nombreFichero),
                    'nombre_original'  => pSQL($f['nombre']),
                    'mime'             => pSQL($f['mime']),
                    'tamano'           => (int) $f['tamano'],
                    'date_add'         => date('Y-m-d H:i:s'),
                ]);
                ++$guardados;
            }
        }

        return $guardados;
    }

    /** Envía una foto al navegador (solo back-office) y termina */
    public function servirAdjunto($idAdjunto, $esAdmin = false)
    {
        $a = Db::getInstance()->getRow('SELECT * FROM `' . _DB_PREFIX_ . 'josra_desistimiento_adjunto` WHERE `id_adjunto` = ' . (int) $idAdjunto);
        $ruta = $a ? $this->getCarpetaAdjuntos() . basename($a['fichero']) : '';
        if (!$esAdmin || !$a || !is_file($ruta)) {
            header('HTTP/1.1 404 Not Found');
            exit;
        }
        header('Content-Type: ' . $a['mime']);
        header('Content-Length: ' . filesize($ruta));
        header('Content-Disposition: inline; filename="' . str_replace('"', '', $a['nombre_original']) . '"');
        header('X-Content-Type-Options: nosniff');
        readfile($ruta);
        exit;
    }

    /* =========================================================
     *  FECHA DE ENTREGA, PLAZOS Y PRODUCTOS DEL PEDIDO
     * ========================================================= */

    /**
     * Fecha de entrega, desde la que cuenta el plazo: la indicada a mano en el
     * pedido o, si no, la ÚLTIMA vez que el pedido pasó a un estado "entregado"
     * (entregas por partes: cuenta la última). Sin entrega: ts = null.
     *
     * @return array ['ts' => int|null, 'origen' => 'manual'|'estado'|'sin_entregar']
     */
    public function getFechaEntregaPedido(Order $order)
    {
        $manual = Db::getInstance()->getValue(
            'SELECT `fecha_entrega` FROM `' . _DB_PREFIX_ . 'josra_desistimiento_entrega` WHERE `id_order` = ' . (int) $order->id
        );
        if ($manual) {
            return ['ts' => strtotime($manual), 'origen' => 'manual'];
        }

        $estados = $this->idsConfig('JOSRA_DESIST_ESTADOS_ENTREGADO');
        if ($estados) {
            $fecha = Db::getInstance()->getValue(
                'SELECT MAX(`date_add`) FROM `' . _DB_PREFIX_ . 'order_history`
                 WHERE `id_order` = ' . (int) $order->id . ' AND `id_order_state` IN (' . implode(',', $estados) . ')'
            );
            if ($fecha) {
                return ['ts' => strtotime($fecha), 'origen' => 'estado'];
            }
        }

        return ['ts' => null, 'origen' => 'sin_entregar'];
    }

    private function getReglasExclusion()
    {
        static $cache = null;
        if ($cache === null) {
            $cache = Db::getInstance()->executeS('SELECT * FROM `' . _DB_PREFIX_ . 'josra_desistimiento_exclusion`') ?: [];
        }

        return $cache;
    }

    /**
     * Regla aplicable a un producto del pedido. Prioridad: producto > cualquiera
     * de sus categorías > fabricante > proveedor.
     */
    private function buscarReglaProducto(array $producto, array $reglas)
    {
        if (empty($reglas)) {
            return null;
        }
        $idProduct = (int) $producto['product_id'];
        $porTipo = ['producto' => [], 'categoria' => [], 'fabricante' => [], 'proveedor' => []];
        foreach ($reglas as $r) {
            if (isset($porTipo[$r['tipo']])) {
                $porTipo[$r['tipo']][(int) $r['id_objeto']] = $r;
            }
        }

        if (isset($porTipo['producto'][$idProduct])) {
            return $porTipo['producto'][$idProduct];
        }
        if (!empty($porTipo['categoria'])) {
            $categorias = Product::getProductCategories($idProduct);
            if (!empty($producto['id_category_default'])) {
                $categorias[] = (int) $producto['id_category_default'];
            }
            // Si una categoría excluye y otra amplía, manda la exclusión
            $encontrada = null;
            foreach ($categorias as $idCat) {
                if (isset($porTipo['categoria'][(int) $idCat])) {
                    $r = $porTipo['categoria'][(int) $idCat];
                    if ($r['modo'] === 'excluir') {
                        return $r;
                    }
                    if ($encontrada === null || (int) $r['dias_ampliados'] > (int) $encontrada['dias_ampliados']) {
                        $encontrada = $r;
                    }
                }
            }
            if ($encontrada !== null) {
                return $encontrada;
            }
        }
        $idFabricante = isset($producto['id_manufacturer']) ? (int) $producto['id_manufacturer'] : 0;
        if ($idFabricante && isset($porTipo['fabricante'][$idFabricante])) {
            return $porTipo['fabricante'][$idFabricante];
        }
        $idProveedor = isset($producto['id_supplier']) ? (int) $producto['id_supplier'] : 0;
        if ($idProveedor && isset($porTipo['proveedor'][$idProveedor])) {
            return $porTipo['proveedor'][$idProveedor];
        }

        return null;
    }

    /**
     * Unidades de cada línea del pedido que ya están en una solicitud vigente.
     * Las solicitudes antiguas sin detalle por productos cuentan como pedido completo.
     *
     * @return array ['lineas' => [id_order_detail => unidades], 'todo' => bool]
     */
    public function getUnidadesYaSolicitadas($idOrder)
    {
        $anuladas = '\'' . implode('\',\'', self::ESTADOS_ANULADOS) . '\'';
        $res = ['lineas' => [], 'todo' => false];

        $solicitudes = Db::getInstance()->executeS(
            'SELECT d.`id_desistimiento`, (SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'josra_desistimiento_linea` l WHERE l.`id_desistimiento` = d.`id_desistimiento`) AS n
             FROM `' . _DB_PREFIX_ . 'josra_desistimiento` d
             WHERE d.`id_order` = ' . (int) $idOrder . ' AND d.`estado` NOT IN (' . $anuladas . ')'
        ) ?: [];
        foreach ($solicitudes as $s) {
            if ((int) $s['n'] === 0) {
                $res['todo'] = true;
            }
        }

        $rows = Db::getInstance()->executeS(
            'SELECT l.`id_order_detail`, SUM(l.`cantidad`) AS unidades
             FROM `' . _DB_PREFIX_ . 'josra_desistimiento_linea` l
             INNER JOIN `' . _DB_PREFIX_ . 'josra_desistimiento` d ON d.`id_desistimiento` = l.`id_desistimiento`
             WHERE d.`id_order` = ' . (int) $idOrder . ' AND d.`estado` NOT IN (' . $anuladas . ')
             GROUP BY l.`id_order_detail`'
        ) ?: [];
        foreach ($rows as $r) {
            $res['lineas'][(int) $r['id_order_detail']] = (int) $r['unidades'];
        }

        return $res;
    }

    /**
     * Productos del pedido con lo que el cliente puede devolver de cada uno.
     *
     * Cada línea: id_order_detail, nombre, referencia, cantidad, ya_solicitadas,
     * disponibles, precio_unitario, excluida, motivo_bloqueo, dias, fecha_fin.
     */
    public function getLineasPedido(Order $order)
    {
        $base = max(14, (int) Configuration::get('JOSRA_DESIST_DIAS'));
        $entrega = $this->getFechaEntregaPedido($order);
        $ya = $this->getUnidadesYaSolicitadas((int) $order->id);
        $reglas = $this->getReglasExclusion();
        $lineas = [];

        foreach ($order->getProducts() as $p) {
            $idDetail = (int) $p['id_order_detail'];
            $regla = $this->buscarReglaProducto($p, $reglas);
            $excluida = $regla && $regla['modo'] === 'excluir';
            $dias = ($regla && $regla['modo'] === 'ampliar') ? max($base, (int) $regla['dias_ampliados']) : $base;
            // Empieza el día siguiente a la entrega y acaba al final del último día
            $fin = $entrega['ts'] !== null
                ? strtotime(date('Y-m-d 23:59:59', strtotime('+' . $dias . ' days', $entrega['ts'])))
                : null;

            $cantidad = (int) $p['product_quantity'] - (int) $p['product_quantity_refunded'];
            $yaSolicitadas = $ya['todo'] ? $cantidad : (isset($ya['lineas'][$idDetail]) ? $ya['lineas'][$idDetail] : 0);
            $libres = max(0, $cantidad - $yaSolicitadas);

            $bloqueo = '';
            if ($excluida) {
                $bloqueo = $this->l('Este producto no admite desistimiento (art. 16 Directiva 2011/83/UE).');
            } elseif ($fin === null && !Configuration::get('JOSRA_DESIST_ANTES_ENTREGA')) {
                $bloqueo = $this->l('Podrás desistir cuando recibas el pedido.');
            } elseif ($fin !== null && time() > $fin) {
                $bloqueo = sprintf($this->l('El plazo para este producto terminó el %s.'), date('d/m/Y', $fin));
            } elseif ($cantidad <= 0) {
                $bloqueo = $this->l('Ya reembolsado.');
            } elseif ($libres === 0) {
                $bloqueo = $this->l('Ya incluido en otra solicitud.');
            }

            $lineas[$idDetail] = [
                'id_order_detail'      => $idDetail,
                'id_product'           => (int) $p['product_id'],
                'id_product_attribute' => (int) $p['product_attribute_id'],
                'nombre'               => $p['product_name'],
                'referencia'           => (string) $p['product_reference'],
                'cantidad'             => $cantidad,
                'ya_solicitadas'       => $yaSolicitadas,
                'disponibles'          => $bloqueo === '' ? $libres : 0,
                'precio_unitario'      => (float) $p['unit_price_tax_incl'],
                'excluida'             => $excluida,
                'motivo_bloqueo'       => $bloqueo,
                'dias'                 => $dias,
                'fecha_fin'            => $fin !== null ? date('d/m/Y', $fin) : '',
                'fin_ts'               => $fin !== null ? $fin : 0,
            ];
        }

        return $lineas;
    }

    /** Unidades que el cliente puede devolver todavía de un pedido */
    public function getUnidadesDisponibles(Order $order)
    {
        $total = 0;
        foreach ($this->getLineasPedido($order) as $l) {
            $total += $l['disponibles'];
        }

        return $total;
    }

    /**
     * Compatibilidad: plazo más largo de los productos con derecho, o null si
     * ningún producto del pedido lo tiene.
     */
    public function getDiasParaPedido(Order $order)
    {
        $max = null;
        foreach ($this->getLineasPedido($order) as $l) {
            if (!$l['excluida']) {
                $max = max((int) $max, $l['dias']);
            }
        }

        return $max;
    }

    /**
     * Filtros del pedido completo: transportista, estado, B2B.
     *
     * @return array ['elegible' => bool, 'motivo' => string|null]
     */
    public function esPedidoElegible(Order $order)
    {
        $carriers = $this->idsConfig('JOSRA_DESIST_CARRIERS_EXCLUIDOS');
        if ($carriers) {
            $carrier = new Carrier((int) $order->id_carrier);
            $refCarrier = Validate::isLoadedObject($carrier) ? (int) $carrier->id_reference : 0;
            foreach ($carriers as $idCarrier) {
                $c = new Carrier((int) $idCarrier);
                if ((int) $idCarrier === (int) $order->id_carrier || (Validate::isLoadedObject($c) && $refCarrier && (int) $c->id_reference === $refCarrier)) {
                    return ['elegible' => false, 'motivo' => $this->l('Los pedidos con este método de envío no admiten desistimiento online. Contacta con nosotros.')];
                }
            }
        }

        $siempreExcluidos = array_filter([
            (int) Configuration::get('PS_OS_CANCELED'),
            (int) Configuration::get('PS_OS_REFUND'),
            (int) Configuration::get('PS_OS_ERROR'),
        ]);
        $estados = array_merge($siempreExcluidos, $this->idsConfig('JOSRA_DESIST_ESTADOS_EXCLUIDOS'), $this->idsConfig('JOSRA_DESIST_ESTADOS_REEMBOLSO'));
        if (in_array((int) $order->current_state, $estados, true)) {
            return ['elegible' => false, 'motivo' => $this->l('El estado actual del pedido (cancelado, reembolsado o similar) no permite el desistimiento.')];
        }

        $grupos = $this->idsConfig('JOSRA_DESIST_GRUPOS_B2B_EXCLUIDOS');
        if ($grupos) {
            $customer = new Customer((int) $order->id_customer);
            if (Validate::isLoadedObject($customer) && in_array((int) $customer->id_default_group, $grupos, true)) {
                return ['elegible' => false, 'motivo' => $this->l('El derecho de desistimiento es solo para consumidores; las compras profesionales (B2B) no lo tienen.')];
            }
        }

        if (Configuration::get('JOSRA_DESIST_EXCLUIR_SI_EMPRESA') && $order->id_address_invoice) {
            $address = new Address((int) $order->id_address_invoice);
            if (Validate::isLoadedObject($address) && trim((string) $address->company) !== '' && trim((string) $address->vat_number) !== '') {
                return ['elegible' => false, 'motivo' => $this->l('Pedido a nombre de una empresa: el derecho de desistimiento es solo para consumidores.')];
            }
        }

        return ['elegible' => true, 'motivo' => null];
    }
}
