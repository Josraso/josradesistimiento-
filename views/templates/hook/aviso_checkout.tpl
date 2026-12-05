{**
 * Aviso en el paso de pago: plazo y quién paga la devolución, antes de aceptar
 * las condiciones (art. 6.1.h e i Directiva 2011/83/UE). El JS lo coloca
 * encima de la casilla de condiciones.
 **}
<div class="josra-aviso-checkout" id="josra-aviso-checkout">
  <strong>{l s='Derecho de desistimiento' mod='josradesistimiento'}:</strong>
  {l s='tienes %s días naturales desde la entrega para desistir sin dar explicaciones.' sprintf=[$josra_dias] mod='josradesistimiento'}
  {$josra_texto_gastos|escape:'html':'UTF-8'}
  {if $josra_url_politica}
    <a href="{$josra_url_politica|escape:'html':'UTF-8'}" target="_blank" rel="noopener">{l s='Política de devoluciones' mod='josradesistimiento'}</a>
  {/if}
</div>
