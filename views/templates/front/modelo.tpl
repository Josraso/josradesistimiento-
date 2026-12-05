{**
 * Modelo de formulario de desistimiento (Anexo I.B Directiva 2011/83/UE).
 * Se usa solo si PrestaShop no puede generar el PDF.
 **}
{extends file='page.tpl'}

{block name='page_title'}
  {l s='Modelo de formulario de desistimiento' mod='josradesistimiento'}
{/block}

{block name='page_content'}
<div class="josra-modelo">
  <p><em>{l s='(solo debe cumplimentar y enviar el presente formulario si desea desistir del contrato)' mod='josradesistimiento'}</em></p>
  <p>— {l s='A la atención de' mod='josradesistimiento'}: <strong>{$josra_modelo.tienda|escape:'html':'UTF-8'}</strong>{if $josra_modelo.direccion}, {$josra_modelo.direccion|escape:'html':'UTF-8'}{/if}{if $josra_modelo.email}, {$josra_modelo.email|escape:'html':'UTF-8'}{/if}</p>
  <p>— {l s='Por la presente le comunico/comunicamos (*) que desisto de mi/desistimos de nuestro (*) contrato de venta del siguiente bien/prestación del siguiente servicio (*)' mod='josradesistimiento'}</p>
  <p class="josra-modelo-linea"></p><p class="josra-modelo-linea"></p>
  <p>— {l s='Pedido el/recibido el (*)' mod='josradesistimiento'}</p><p class="josra-modelo-linea"></p>
  <p>— {l s='Nombre del consumidor o de los consumidores' mod='josradesistimiento'}</p><p class="josra-modelo-linea"></p>
  <p>— {l s='Domicilio del consumidor o de los consumidores' mod='josradesistimiento'}</p><p class="josra-modelo-linea"></p>
  <p>— {l s='Firma del consumidor o de los consumidores (solo si el presente formulario se presenta en papel)' mod='josradesistimiento'}</p><p class="josra-modelo-linea"></p>
  <p>— {l s='Fecha' mod='josradesistimiento'}</p><p class="josra-modelo-linea"></p>
  <p><small>(*) {l s='Táchese lo que no proceda.' mod='josradesistimiento'}</small></p>
  <p><button type="button" class="btn btn-secondary" onclick="window.print();">{l s='Imprimir' mod='josradesistimiento'}</button></p>
</div>
{/block}
