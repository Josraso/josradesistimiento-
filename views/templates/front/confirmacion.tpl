{**
 * Solicitud registrada: acuse de recibo en pantalla y, si está activa,
 * oferta de saldo en tienda o cambio (siempre opcional para el cliente).
 **}

{extends file='page.tpl'}

{block name='page_title'}
  {l s='Solicitud recibida' mod='josradesistimiento'}
{/block}

{block name='page_content'}
<div class="josra-page-confirmacion">

  <div class="josra-acuse alert alert-success">
    <h4><i class="material-icons">check_circle</i> {l s='Tu solicitud de desistimiento se ha registrado' mod='josradesistimiento'}</h4>
    <p><strong>{l s='Hola' mod='josradesistimiento'} {$josra_nombre|escape:'html':'UTF-8'},</strong></p>
    <p>{$josra_msg_recibido|escape:'html':'UTF-8'}</p>
    {if $josra_msg_email}<p>{$josra_msg_email|escape:'html':'UTF-8'}</p>{/if}
    <p class="josra-numero-solicitud">
      <strong>{l s='Número de solicitud:' mod='josradesistimiento'}</strong> #JOSRA-{$josra_id_desistimiento|intval}
    </p>
    {if $josra_lineas}
      <ul>
        {foreach $josra_lineas as $linea}
          <li>{$linea.cantidad|intval} × {$linea.nombre_producto|escape:'html':'UTF-8'}</li>
        {/foreach}
      </ul>
    {/if}
    <p>
      <a href="{$josra_url_pdf|escape:'html':'UTF-8'}" class="btn btn-secondary btn-sm" target="_blank" rel="noopener">{l s='Descargar acuse en PDF' mod='josradesistimiento'}</a>
      <a href="{$josra_url_seguimiento|escape:'html':'UTF-8'}" class="btn btn-secondary btn-sm">{l s='Ver el estado de la solicitud' mod='josradesistimiento'}</a>
    </p>
  </div>

  {if $josra_retencion}
  <div class="josra-retencion-bloque card">
    <div class="card-header josra-retencion-header">
      <h5>{l s='¿Podemos hacer algo antes de tramitar la devolución?' mod='josradesistimiento'}</h5>
    </div>
    <div class="card-body">
      <p>{l s='Es totalmente opcional. Si prefieres seguir con el desistimiento y el reembolso, deja marcada la última opción.' mod='josradesistimiento'}</p>

      <form method="post" action="{$josra_action_url|escape:'html':'UTF-8'}" id="josra-form-retencion">
        <input type="hidden" name="action" value="retencion">
        <input type="hidden" name="josra_id_desistimiento" value="{$josra_id_desistimiento|intval}">
        <input type="hidden" name="josra_token_solicitud" value="{$josra_token_solicitud|escape:'html':'UTF-8'}">

        <div class="josra-opciones-retencion">
          {if $josra_bono_pct > 0}
          <div class="josra-opcion josra-opcion-saldo">
            <label class="josra-opcion-label">
              <input type="radio" name="josra_opcion_retencion" value="saldo">
              <div class="josra-opcion-contenido">
                <span class="josra-opcion-titulo">{$josra_texto_saldo|escape:'html':'UTF-8'}</span>
                <span class="josra-opcion-desc">{$josra_desc_saldo|escape:'html':'UTF-8'}</span>
              </div>
            </label>
          </div>
          {/if}

          <div class="josra-opcion josra-opcion-cambio">
            <label class="josra-opcion-label">
              <input type="radio" name="josra_opcion_retencion" value="cambio">
              <div class="josra-opcion-contenido">
                <span class="josra-opcion-titulo">{l s='Prefiero cambiar el producto' mod='josradesistimiento'}</span>
                <span class="josra-opcion-desc">{l s='Si es por talla, color o modelo, gestionamos el cambio.' mod='josradesistimiento'}</span>
              </div>
            </label>
          </div>

          <div class="josra-opcion josra-opcion-continuar">
            <label class="josra-opcion-label">
              <input type="radio" name="josra_opcion_retencion" value="continuar" checked>
              <div class="josra-opcion-contenido">
                <span class="josra-opcion-titulo">{l s='Seguir con el desistimiento y el reembolso' mod='josradesistimiento'}</span>
                <span class="josra-opcion-desc">{l s='Tramitaremos la devolución y el reembolso en los plazos legales.' mod='josradesistimiento'}</span>
              </div>
            </label>
          </div>
        </div>

        <div class="josra-retencion-actions">
          <button type="submit" class="btn btn-primary">{l s='Confirmar mi elección' mod='josradesistimiento'}</button>
        </div>
      </form>
    </div>
  </div>
  {/if}

  <div class="josra-info-adicional">
    <h6>{l s='¿Qué pasa ahora?' mod='josradesistimiento'}</h6>
    <ul>
      <li>{l s='Revisaremos la solicitud y te escribiremos con los pasos para enviarnos los productos.' mod='josradesistimiento'}</li>
      <li>{l s='Tienes 14 días desde hoy para enviarlos. Te devolveremos el dinero como máximo en 14 días, con el mismo medio de pago.' mod='josradesistimiento'}</li>
      <li>{l s='Mientras no la tramitemos, puedes cancelar la solicitud desde el enlace del correo.' mod='josradesistimiento'}</li>
    </ul>
    <a href="{$urls.pages.index}" class="btn btn-secondary">{l s='Volver a la tienda' mod='josradesistimiento'}</a>
  </div>
</div>
{/block}
