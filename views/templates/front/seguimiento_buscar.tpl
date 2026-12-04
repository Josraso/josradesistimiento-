{**
 * Consulta de una solicitud de desistimiento sin cuenta: referencia + email.
 **}

{extends file='page.tpl'}

{block name='page_title'}
  {l s='Consultar mi desistimiento' mod='josradesistimiento'}
{/block}

{block name='page_content'}
<div class="josra-page-seguimiento">

  {if isset($josra_errores) && $josra_errores}
    <div class="alert alert-danger">
      <ul>
        {foreach $josra_errores as $error}
          <li>{$error|escape:'html':'UTF-8'}</li>
        {/foreach}
      </ul>
    </div>
  {/if}

  <p>{l s='Escribe la referencia del pedido y el email con el que compraste para ver el estado de tu solicitud, descargar el acuse o cancelarla.' mod='josradesistimiento'}</p>

  <form method="post" action="{$josra_action_url|escape:'html':'UTF-8'}" class="josra-form-buscar">
    <input type="hidden" name="action" value="buscar">
    <input type="hidden" name="token" value="{$josra_token|escape:'html':'UTF-8'}">
    <div class="form-group">
      <label for="josra_s_referencia" class="required">{l s='Referencia del pedido' mod='josradesistimiento'}</label>
      <input type="text" id="josra_s_referencia" name="josra_referencia" class="form-control" required maxlength="64" value="{$josra_referencia|escape:'html':'UTF-8'}">
    </div>
    <div class="form-group">
      <label for="josra_s_email" class="required">{l s='Email' mod='josradesistimiento'}</label>
      <input type="email" id="josra_s_email" name="josra_email" class="form-control" required maxlength="255" value="{$josra_email|escape:'html':'UTF-8'}">
    </div>
    <button type="submit" class="btn btn-primary">{l s='Buscar' mod='josradesistimiento'}</button>
  </form>
</div>
{/block}
