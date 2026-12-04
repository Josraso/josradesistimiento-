{**
 * Lista de solicitudes de desistimiento del cliente.
 **}

{extends file=$josra_layout}

{block name='page_title'}
  {l s='Mis desistimientos' mod='josradesistimiento'}
{/block}

{block name='page_content'}
<div class="josra-page-seguimiento">
  {if $josra_solicitudes}
    <table class="table table-striped table-bordered">
      <thead class="thead-default">
        <tr>
          <th>{l s='Nº' mod='josradesistimiento'}</th>
          <th>{l s='Pedido' mod='josradesistimiento'}</th>
          <th>{l s='Fecha' mod='josradesistimiento'}</th>
          <th>{l s='Estado' mod='josradesistimiento'}</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        {foreach $josra_solicitudes as $s}
          <tr>
            <td>#JOSRA-{$s.id_desistimiento|intval}</td>
            <td>{$s.reference|escape:'html':'UTF-8'}</td>
            <td>{$s.fecha|escape:'html':'UTF-8'}</td>
            <td><span class="josra-estado josra-estado-{$s.estado_clase|escape:'html':'UTF-8'}">{$s.estado_label|escape:'html':'UTF-8'}</span></td>
            <td class="text-right"><a href="{$s.url|escape:'html':'UTF-8'}" class="btn btn-secondary btn-sm">{l s='Ver' mod='josradesistimiento'}</a></td>
          </tr>
        {/foreach}
      </tbody>
    </table>
  {else}
    <div class="alert alert-info">{l s='No tienes solicitudes de desistimiento.' mod='josradesistimiento'}</div>
  {/if}
  <p><a href="{$josra_url_desistir|escape:'html':'UTF-8'}" class="btn btn-primary">{l s='Nueva solicitud de desistimiento' mod='josradesistimiento'}</a></p>
</div>
{/block}
