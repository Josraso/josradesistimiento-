{**
 * Ficha de una solicitud de desistimiento para el cliente.
 **}

{extends file='page.tpl'}

{block name='page_title'}
  {l s='Solicitud de desistimiento' mod='josradesistimiento'} #JOSRA-{$josra_s.id_desistimiento|intval}
{/block}

{block name='page_content'}
<div class="josra-page-seguimiento">

  {foreach $josra_mensajes as $m}
    <div class="alert alert-{$m.tipo|escape:'html':'UTF-8'}">{$m.texto|escape:'html':'UTF-8'}</div>
  {/foreach}

  <p>
    <span class="josra-estado josra-estado-{$josra_estado_clase|escape:'html':'UTF-8'}">{$josra_estado_label|escape:'html':'UTF-8'}</span>
  </p>

  <div class="row">
    <div class="col-md-6">
      <h4>{l s='Datos' mod='josradesistimiento'}</h4>
      <p>
        <strong>{l s='Pedido' mod='josradesistimiento'}:</strong> {$josra_s.reference|escape:'html':'UTF-8'}<br>
        <strong>{l s='Nombre' mod='josradesistimiento'}:</strong> {$josra_s.nombre|escape:'html':'UTF-8'}<br>
        <strong>{l s='Email' mod='josradesistimiento'}:</strong> {$josra_s.email|escape:'html':'UTF-8'}<br>
        <strong>{l s='Motivo' mod='josradesistimiento'}:</strong> {$josra_motivo_label|escape:'html':'UTF-8'}
        {if $josra_num_fotos}<br><strong>{l s='Fotos enviadas' mod='josradesistimiento'}:</strong> {$josra_num_fotos|intval}{/if}
      </p>

      <h4>{l s='Productos' mod='josradesistimiento'}</h4>
      {if $josra_lineas}
        <ul>
          {foreach $josra_lineas as $linea}
            <li>{$linea.cantidad|intval} × {$linea.nombre_producto|escape:'html':'UTF-8'}</li>
          {/foreach}
        </ul>
      {else}
        <p>{l s='Todo el pedido.' mod='josradesistimiento'}</p>
      {/if}
    </div>

    <div class="col-md-6">
      <h4>{l s='Seguimiento' mod='josradesistimiento'}</h4>
      <ul class="josra-timeline">
        {foreach $josra_pasos as $paso}
          <li>{if $paso.fecha}<small class="text-muted">{$paso.fecha|escape:'html':'UTF-8'}</small><br>{/if}{$paso.texto|escape:'html':'UTF-8'}</li>
        {/foreach}
      </ul>
      {if $josra_s.estado == 'rechazado' && $josra_s.motivo_rechazo}
        <div class="alert alert-warning">
          <strong>{l s='Motivo del rechazo' mod='josradesistimiento'}:</strong><br>{$josra_s.motivo_rechazo|escape:'html':'UTF-8'|nl2br}
        </div>
      {/if}
    </div>
  </div>

  {if $josra_s.estado != 'rechazado' && $josra_s.estado != 'cancelado'}
    <div class="alert alert-info">
      <strong>{l s='Cómo devolver los productos' mod='josradesistimiento'}</strong><br>
      {if $josra_direccion}{l s='Envíalos a:' mod='josradesistimiento'}<br>{$josra_direccion|escape:'html':'UTF-8'|nl2br}<br>{/if}
      {if $josra_gastos == 'comercio'}
        {l s='Los gastos de devolución los paga la tienda.' mod='josradesistimiento'}
      {else}
        {l s='Los gastos de devolución los pagas tú.' mod='josradesistimiento'}
      {/if}
      {l s='Tienes 14 días desde la solicitud para enviarlos.' mod='josradesistimiento'}
    </div>
  {/if}

  <p>
    <a href="{$josra_url_pdf|escape:'html':'UTF-8'}" class="btn btn-secondary" target="_blank" rel="noopener">{l s='Descargar acuse en PDF' mod='josradesistimiento'}</a>
    <a href="{$josra_url_lista|escape:'html':'UTF-8'}" class="btn btn-secondary">{l s='Mis desistimientos' mod='josradesistimiento'}</a>
  </p>

  {if $josra_cancelable}
    <form method="post" action="{$josra_action_url|escape:'html':'UTF-8'}" class="josra-form-cancelar"
          onsubmit="return confirm('{l s='¿Seguro que quieres cancelar la solicitud? Te quedarás con los productos.' mod='josradesistimiento' js=1}');">
      <input type="hidden" name="action" value="cancelar">
      <input type="hidden" name="id" value="{$josra_s.id_desistimiento|intval}">
      <input type="hidden" name="t" value="{$josra_s.token|escape:'html':'UTF-8'}">
      <input type="hidden" name="token" value="{$josra_token|escape:'html':'UTF-8'}">
      <button type="submit" class="btn btn-link josra-btn-cancelar-solicitud">{l s='Cancelar mi solicitud de desistimiento' mod='josradesistimiento'}</button>
    </form>
  {/if}
</div>
{/block}
