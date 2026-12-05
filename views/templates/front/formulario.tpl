{**
 * Paso 1 — Datos, pedido y motivo.
 * Art. 11 bis Directiva 2011/83/UE (Directiva (UE) 2023/2673): datos mínimos,
 * sin registro obligatorio, confirmación en un segundo paso.
 **}

{extends file='page.tpl'}

{block name='page_title'}
  {l s='Desistir del contrato' mod='josradesistimiento'}
{/block}

{block name='page_content'}
<div class="josra-page-formulario">

  <ol class="josra-pasos">
    <li class="josra-paso-activo">1. {l s='Tus datos y el pedido' mod='josradesistimiento'}</li>
    <li>2. {l s='Productos y confirmación' mod='josradesistimiento'}</li>
  </ol>

  <div class="josra-aviso-legal alert alert-info">
    <p><strong>{l s='Tu derecho de desistimiento' mod='josradesistimiento'}</strong></p>
    <p>
      {l s='Tienes %s días naturales desde el día siguiente a recibir el pedido para desistir de la compra, sin dar explicaciones (si llega por partes, desde la última entrega). Puedes devolver todo el pedido o solo algunos productos.' sprintf=[$josra_dias] mod='josradesistimiento'}
    </p>
    {if $josra_gastos_devolucion == 'comercio'}
      <p>{l s='Los gastos de devolución los paga la tienda.' mod='josradesistimiento'}</p>
    {else}
      <p>{l s='Los gastos de devolución los pagas tú, salvo que se indique lo contrario.' mod='josradesistimiento'}</p>
    {/if}
    {if $josra_direccion_devolucion}
      <p><strong>{l s='Dirección de devolución:' mod='josradesistimiento'}</strong><br>{$josra_direccion_devolucion|escape:'html':'UTF-8'|nl2br}</p>
    {/if}
    {if $josra_politica_texto}
      <p>{$josra_politica_texto|escape:'html':'UTF-8'|nl2br}</p>
    {/if}
    {if $josra_politica_url}
      <p><a href="{$josra_politica_url|escape:'html':'UTF-8'}" target="_blank" rel="noopener">{l s='Consulta la política de desistimiento completa' mod='josradesistimiento'}</a></p>
    {/if}
    <p><a href="{$josra_url_modelo|escape:'html':'UTF-8'}" target="_blank" rel="noopener">{l s='Formulario de desistimiento (modelo oficial), por si prefieres enviarlo por email o correo postal.' mod='josradesistimiento'}</a></p>
    <p><a href="{$josra_url_seguimiento|escape:'html':'UTF-8'}">{l s='¿Ya enviaste una solicitud? Consulta su estado aquí.' mod='josradesistimiento'}</a></p>
  </div>

  {if isset($josra_errores) && $josra_errores}
    <div class="alert alert-danger">
      <ul>
        {foreach $josra_errores as $error}
          <li>{$error|escape:'html':'UTF-8'}</li>
        {/foreach}
      </ul>
    </div>
  {/if}

  {if $josra_logueado && !$josra_pedidos}
    <div class="alert alert-warning josra-sin-pedidos">
      <p><strong>{l s='Ahora mismo no tienes ningún pedido del que puedas desistir.' mod='josradesistimiento'}</strong></p>
      <p>{l s='El plazo ha terminado, los productos no admiten desistimiento o ya los incluiste en otra solicitud.' mod='josradesistimiento'}</p>
    </div>
    {if $josra_pedidos_no_disponibles}
      <table class="table table-striped table-bordered">
        <thead class="thead-default">
          <tr>
            <th>{l s='Pedido' mod='josradesistimiento'}</th>
            <th>{l s='Fecha' mod='josradesistimiento'}</th>
            <th>{l s='Por qué no se puede' mod='josradesistimiento'}</th>
          </tr>
        </thead>
        <tbody>
          {foreach $josra_pedidos_no_disponibles as $pedido}
            <tr>
              <td>{$pedido.reference|escape:'html':'UTF-8'}</td>
              <td>{$pedido.fecha|escape:'html':'UTF-8'}</td>
              <td>{$pedido.motivo|escape:'html':'UTF-8'}</td>
            </tr>
          {/foreach}
        </tbody>
      </table>
    {/if}
    <p>
      <a href="{$josra_url_seguimiento|escape:'html':'UTF-8'}" class="btn btn-secondary">{l s='Ver mis solicitudes de desistimiento' mod='josradesistimiento'}</a>
      <a href="{$urls.pages.contact}" class="btn btn-secondary">{l s='Contactar con la tienda' mod='josradesistimiento'}</a>
    </p>
  {else}
  <form method="post" action="{$josra_action_url|escape:'html':'UTF-8'}" id="josra-form-desistimiento" novalidate>
    <input type="hidden" name="action" value="enviar">
    <input type="hidden" name="token" value="{$josra_token|escape:'html':'UTF-8'}">

    <div class="form-group">
      <label for="josra_nombre" class="required">{l s='Nombre y apellidos' mod='josradesistimiento'}</label>
      <input type="text" id="josra_nombre" name="josra_nombre" class="form-control" required maxlength="150"
             value="{$josra_nombre|escape:'html':'UTF-8'}" autocomplete="name">
    </div>

    <div class="form-group">
      <label for="josra_email" class="required">{l s='Email' mod='josradesistimiento'}</label>
      <input type="email" id="josra_email" name="josra_email" class="form-control" required maxlength="255"
             value="{$josra_email|escape:'html':'UTF-8'}" autocomplete="email">
      <small class="form-text text-muted">{l s='El mismo con el que hiciste el pedido.' mod='josradesistimiento'}</small>
    </div>

    <div class="form-group">
      {if $josra_pedidos}
        <label class="required">{l s='¿De qué pedido quieres desistir?' mod='josradesistimiento'}</label>
        <div class="josra-lista-pedidos" id="josra_referencia">
          {foreach $josra_pedidos as $pedido}
            <label class="josra-pedido-opcion">
              <input type="radio" name="josra_referencia" value="{$pedido.reference|escape:'html':'UTF-8'}"
                     {if $pedido.reference == $josra_referencia || count($josra_pedidos) == 1}checked{/if} required>
              <span>
                <strong>{$pedido.reference|escape:'html':'UTF-8'}</strong> — {$pedido.fecha|escape:'html':'UTF-8'} — {$pedido.precio_formateado|escape:'html':'UTF-8'}<br>
                <small class="text-muted">
                  {if $pedido.plazo}{l s='Puedes desistir hasta el' mod='josradesistimiento'} {$pedido.plazo|escape:'html':'UTF-8'}{else}{l s='Aún no consta la entrega: puedes desistir ya.' mod='josradesistimiento'}{/if}
                </small>
              </span>
            </label>
          {/foreach}
        </div>
        <small class="form-text text-muted">{l s='Solo salen los pedidos en los que aún te queda algún producto por devolver dentro de plazo. En el siguiente paso eliges los productos.' mod='josradesistimiento'}</small>
      {else}
        <label for="josra_referencia" class="required">{l s='Referencia del pedido' mod='josradesistimiento'}</label>
        <input type="text" id="josra_referencia" name="josra_referencia" class="form-control" required maxlength="64"
               value="{$josra_referencia|escape:'html':'UTF-8'}">
        <small class="form-text text-muted">{l s='La encontrarás en el correo de confirmación del pedido.' mod='josradesistimiento'}</small>
      {/if}
    </div>

    <div class="form-group">
      <label for="josra_motivo">{l s='Motivo (opcional)' mod='josradesistimiento'}</label>
      <select id="josra_motivo" name="josra_motivo" class="form-control custom-select"
              data-otro-obligatorio="{if $josra_motivo_otro_obligatorio}1{else}0{/if}">
        <option value="">{l s='Prefiero no indicarlo' mod='josradesistimiento'}</option>
        {foreach $josra_motivos as $key => $label}
          <option value="{$key|escape:'html':'UTF-8'}"{if $key == $josra_motivo_sel} selected{/if}>{$label|escape:'html':'UTF-8'}</option>
        {/foreach}
      </select>
      <small class="form-text text-muted">{l s='No tienes que justificar el desistimiento; el motivo solo nos ayuda a mejorar.' mod='josradesistimiento'}</small>
    </div>

    <div class="form-group">
      <label for="josra_comentario" id="josra_comentario_label">{l s='Comentario (opcional)' mod='josradesistimiento'}</label>
      <textarea id="josra_comentario" name="josra_comentario" class="form-control" rows="3" maxlength="1000">{$josra_comentario|escape:'html':'UTF-8'}</textarea>
      {if $josra_motivo_otro_obligatorio}
        <small class="form-text text-muted">{l s='Si eliges "Otro motivo", cuéntanos el motivo aquí.' mod='josradesistimiento'}</small>
      {/if}
    </div>

    <div class="josra-gdpr-notice">
      <small>{l s='Usaremos estos datos solo para gestionar tu desistimiento y enviarte el acuse de recibo, según nuestra política de privacidad.' mod='josradesistimiento'}</small>
    </div>

    <div class="josra-form-actions">
      <button type="submit" id="josra-btn-enviar" class="btn btn-primary josra-btn-submit"
              data-loading-text="{l s='Comprobando...' mod='josradesistimiento'}">
        {l s='Continuar: elegir productos' mod='josradesistimiento'}
      </button>
      <a href="{$urls.pages.index}" class="btn btn-secondary josra-btn-cancelar">{l s='Volver a la tienda' mod='josradesistimiento'}</a>
    </div>
  </form>
  {/if}
</div>
{/block}
