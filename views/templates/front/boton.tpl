{**
 * Botón de desistimiento según el contexto (pie, producto, cuenta, pedido).
 * Directiva (UE) 2023/2673: visible, inequívoco y sin barreras.
 **}

{if $josra_contexto === 'cuenta'}
  <a class="col-lg-4 col-md-6 col-sm-6 col-xs-12" id="josra-mis-desistimientos" href="{$josra_url_seguimiento|escape:'html':'UTF-8'}">
    <span class="link-item">
      <i class="material-icons">undo</i>
      {l s='Mis desistimientos' mod='josradesistimiento'}
    </span>
  </a>
  <a class="col-lg-4 col-md-6 col-sm-6 col-xs-12" id="josra-desistir-cuenta" href="{$josra_url_desistir|escape:'html':'UTF-8'}">
    <span class="link-item">
      <i class="material-icons">assignment_return</i>
      {$josra_texto_boton|escape:'html':'UTF-8'}
    </span>
  </a>
{else}
<div class="josra-desistimiento-widget josra-contexto-{$josra_contexto|escape:'html':'UTF-8'}">

  {if $josra_contexto === 'footer'}
    <div class="josra-footer-block">
      <span class="josra-texto-legal">
        {l s='Tienes derecho a desistir de tu compra en un plazo de %s días.' sprintf=[$josra_dias] mod='josradesistimiento'}
      </span>
      <a href="{$josra_url_desistir|escape:'html':'UTF-8'}"
         class="josra-btn-desistir"
         style="background-color:{$josra_color_boton|escape:'html':'UTF-8'}"
         aria-label="{l s='Iniciar proceso de desistimiento' mod='josradesistimiento'}">
        <i class="material-icons josra-icon" aria-hidden="true">undo</i>
        {$josra_texto_boton|escape:'html':'UTF-8'}
      </a>
    </div>

  {elseif $josra_contexto === 'pedido' && $josra_referencia && !$josra_puede_desistir}
    {if $josra_tiene_solicitud}
      <div class="josra-pedido-block">
        <a href="{$josra_url_seguimiento|escape:'html':'UTF-8'}" class="josra-link-seguimiento">
          {l s='Ver mis solicitudes de desistimiento' mod='josradesistimiento'}
        </a>
      </div>
    {/if}

  {elseif $josra_contexto === 'pedido' && $josra_referencia}
    <div class="josra-pedido-block">
      <a href="{$josra_url_desistir|escape:'html':'UTF-8'}"
         class="josra-btn-desistir josra-btn-sm"
         style="background-color:{$josra_color_boton|escape:'html':'UTF-8'}">
        {$josra_texto_boton|escape:'html':'UTF-8'}
      </a>
      {if $josra_tiene_solicitud}
        <a href="{$josra_url_seguimiento|escape:'html':'UTF-8'}" class="josra-link-seguimiento">
          {l s='Ver mis solicitudes de desistimiento' mod='josradesistimiento'}
        </a>
      {/if}
      <small class="josra-plazo-info">
        {if $josra_plazo_pedido}
          {l s='Puedes desistir hasta el %s.' sprintf=[$josra_plazo_pedido] mod='josradesistimiento'}
        {else}
          {l s='Derecho de desistimiento: %s días desde la entrega.' sprintf=[$josra_dias] mod='josradesistimiento'}
        {/if}
      </small>
    </div>

  {elseif $josra_contexto === 'producto'}
    <div class="josra-producto-block">
      <a href="{$josra_url_desistir|escape:'html':'UTF-8'}"
         class="josra-btn-desistir josra-btn-outline"
         style="border-color:{$josra_color_boton|escape:'html':'UTF-8'}; color:{$josra_color_boton|escape:'html':'UTF-8'}">
        {$josra_texto_boton|escape:'html':'UTF-8'}
      </a>
      <small class="josra-plazo-info">
        {l s='%s días para desistir desde la recepción.' sprintf=[$josra_dias] mod='josradesistimiento'}
      </small>
    </div>
  {/if}

</div>
{/if}
