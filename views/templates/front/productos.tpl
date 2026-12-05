{**
 * Paso 2 — Productos que se devuelven, fotos y confirmación del desistimiento.
 **}

{extends file='page.tpl'}

{block name='page_title'}
  {l s='Desistir del contrato' mod='josradesistimiento'}
{/block}

{block name='page_content'}
<div class="josra-page-productos">

  <ol class="josra-pasos">
    <li>1. {l s='Tus datos y el pedido' mod='josradesistimiento'}</li>
    <li class="josra-paso-activo">2. {l s='Productos y confirmación' mod='josradesistimiento'}</li>
  </ol>

  {if isset($josra_errores) && $josra_errores}
    <div class="alert alert-danger">
      <ul>
        {foreach $josra_errores as $error}
          <li>{$error|escape:'html':'UTF-8'}</li>
        {/foreach}
      </ul>
    </div>
  {/if}

  <div class="josra-resumen-datos card card-block">
    <p>
      <strong>{l s='Pedido' mod='josradesistimiento'}:</strong> {$josra_valores.referencia|escape:'html':'UTF-8'}<br>
      <strong>{l s='Nombre' mod='josradesistimiento'}:</strong> {$josra_valores.nombre|escape:'html':'UTF-8'}<br>
      <strong>{l s='Email' mod='josradesistimiento'}:</strong> {$josra_valores.email|escape:'html':'UTF-8'}<br>
      <strong>{l s='Motivo' mod='josradesistimiento'}:</strong> {$josra_motivo_label|escape:'html':'UTF-8'}<br>
      {if $josra_fecha_entrega}
        <strong>{l s='Entregado el' mod='josradesistimiento'}:</strong> {$josra_fecha_entrega|escape:'html':'UTF-8'}
      {else}
        <strong>{l s='Entrega' mod='josradesistimiento'}:</strong> {l s='aún no consta que lo hayas recibido; puedes desistir igualmente y el plazo empezará al recibirlo.' mod='josradesistimiento'}
      {/if}
    </p>
  </div>

  <form method="post" action="{$josra_action_url|escape:'html':'UTF-8'}" id="josra-form-productos" enctype="multipart/form-data" novalidate>
    <input type="hidden" name="action" value="confirmar_envio">
    <input type="hidden" name="token" value="{$josra_token|escape:'html':'UTF-8'}">
    <input type="hidden" name="josra_nombre" value="{$josra_valores.nombre|escape:'html':'UTF-8'}">
    <input type="hidden" name="josra_email" value="{$josra_valores.email|escape:'html':'UTF-8'}">
    <input type="hidden" name="josra_referencia" value="{$josra_valores.referencia|escape:'html':'UTF-8'}">
    <input type="hidden" name="josra_motivo" value="{$josra_valores.motivo|escape:'html':'UTF-8'}">
    <input type="hidden" name="josra_comentario" value="{$josra_valores.comentario|escape:'html':'UTF-8'}">

    <h4>{l s='¿Qué productos devuelves?' mod='josradesistimiento'}</h4>
    <table class="table josra-tabla-productos">
      <thead>
        <tr>
          <th></th>
          <th>{l s='Producto' mod='josradesistimiento'}</th>
          <th class="text-center">{l s='Unidades a devolver' mod='josradesistimiento'}</th>
          <th class="text-right">{l s='Precio unidad' mod='josradesistimiento'}</th>
        </tr>
      </thead>
      <tbody>
        {foreach $josra_lineas as $linea}
          <tr class="{if $linea.disponibles <= 0}josra-linea-bloqueada{/if}">
            <td>
              <input type="checkbox" class="josra-check-linea" id="josra_linea_{$linea.id_order_detail|intval}"
                     name="josra_linea[{$linea.id_order_detail|intval}]" value="1"
                     {if $linea.disponibles <= 0}disabled{elseif $linea.marcada}checked{/if}>
            </td>
            <td>
              <label for="josra_linea_{$linea.id_order_detail|intval}">{$linea.nombre|escape:'html':'UTF-8'}</label>
              {if $linea.referencia}<br><small class="text-muted">{$linea.referencia|escape:'html':'UTF-8'}</small>{/if}
              {if $linea.disponibles > 0}
                {if $linea.fecha_fin}<br><small class="text-muted">{l s='Plazo hasta el' mod='josradesistimiento'} {$linea.fecha_fin|escape:'html':'UTF-8'}</small>{/if}
              {else}
                <br><small class="josra-bloqueo">{$linea.motivo_bloqueo|escape:'html':'UTF-8'}</small>
              {/if}
            </td>
            <td class="text-center">
              {if $linea.disponibles > 1}
                <select name="josra_cantidad[{$linea.id_order_detail|intval}]" class="form-control josra-cantidad">
                  {for $q=1 to $linea.disponibles}
                    <option value="{$q}"{if $q == $linea.cantidad_sel} selected{/if}>{$q}</option>
                  {/for}
                </select>
                <small class="text-muted">{l s='de' mod='josradesistimiento'} {$linea.disponibles|intval}</small>
              {elseif $linea.disponibles == 1}
                1
                <input type="hidden" name="josra_cantidad[{$linea.id_order_detail|intval}]" value="1">
              {else}
                —
              {/if}
            </td>
            <td class="text-right">{$linea.precio_formateado|escape:'html':'UTF-8'}</td>
          </tr>
        {/foreach}
      </tbody>
    </table>

    {if $josra_adjuntos}
      <div class="form-group josra-fotos">
        <label for="josra_fotos">{l s='Fotos (opcional)' mod='josradesistimiento'}</label>
        <input type="file" id="josra_fotos" name="josra_fotos[]" class="form-control" multiple
               accept="image/jpeg,image/png,image/webp,image/gif"
               data-max="{$josra_adjuntos_max|intval}" data-max-mb="{$josra_adjuntos_mb|intval}">
        <small class="form-text text-muted">
          {l s='Si el producto llegó dañado o con un defecto, una foto nos ayuda a resolverlo antes. Hasta' mod='josradesistimiento'}
          {$josra_adjuntos_max|intval} {l s='fotos de' mod='josradesistimiento'} {$josra_adjuntos_mb|intval} MB.
        </small>
      </div>
    {/if}

    <div class="alert alert-warning josra-aviso-confirmar">
      {l s='Al pulsar "Confirmar desistimiento" comunicas a la tienda que desistes del contrato para los productos marcados. Recibirás al momento un acuse de recibo por email.' mod='josradesistimiento'}
    </div>

    <div class="josra-form-actions">
      <button type="submit" id="josra-btn-confirmar" class="btn btn-primary josra-btn-submit"
              data-loading-text="{l s='Enviando...' mod='josradesistimiento'}">
        {l s='Confirmar desistimiento' mod='josradesistimiento'}
      </button>
      <a href="{$josra_action_url|escape:'html':'UTF-8'}" class="btn btn-secondary">{l s='Volver' mod='josradesistimiento'}</a>
    </div>
  </form>
</div>
{/block}
