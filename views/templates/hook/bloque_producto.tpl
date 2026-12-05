{**
 * Aviso de desistimiento en la ficha de producto.
 **}
<div class="josra-bloque-producto josra-bloque-{$josra_bloque_posicion|escape:'html':'UTF-8'}">
  {if $josra_bloque_posicion != 'tab'}
    <p class="josra-bloque-titulo">{l s='Derecho de desistimiento' mod='josradesistimiento'}</p>
  {/if}
  {if $josra_bloque_exento}
    <p>{l s='Este producto no admite desistimiento por su naturaleza (art. 16 de la Directiva 2011/83/UE: por ejemplo, hecho a medida, perecedero o precintado por higiene).' mod='josradesistimiento'}</p>
  {else}
    <p>{$josra_bloque_texto|escape:'html':'UTF-8'} {$josra_texto_gastos|escape:'html':'UTF-8'}</p>
    {if $josra_bloque_ampliado}
      <p><strong>{l s='Este producto tiene un plazo ampliado de' mod='josradesistimiento'} {$josra_bloque_dias|intval} {l s='días.' mod='josradesistimiento'}</strong></p>
    {/if}
  {/if}
  <p class="josra-bloque-enlaces">
    {if $josra_url_politica}
      <a href="{$josra_url_politica|escape:'html':'UTF-8'}">{l s='Entrega y devoluciones' mod='josradesistimiento'}</a> ·
    {/if}
    <a href="{$josra_url_modelo|escape:'html':'UTF-8'}" target="_blank" rel="noopener">{l s='Formulario de desistimiento' mod='josradesistimiento'}</a> ·
    <a href="{$josra_url_desistir|escape:'html':'UTF-8'}">{$josra_texto_boton|escape:'html':'UTF-8'}</a>
  </p>
</div>
