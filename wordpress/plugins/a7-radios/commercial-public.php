<?php
namespace A7Radios;
defined('ABSPATH') || exit;

function commercial_banner_html(): void {
    if (!commercial_settings()['banner']) return;
    ?>
    <aside class="commercial-banner" aria-label="Destaques comerciais"><div class="shell commercial-banner-inner">
        <span class="commercial-star" aria-hidden="true">★</span>
        <p><strong>Destaque sua rádio!</strong><span>Amplie a visibilidade da sua emissora.</span></p>
        <a class="button secondary" href="/destaque-sua-radio/">Conheça os planos</a>
    </div></aside>
    <?php
}

function commercial_page_html(): void {
    $plans = commercial_public()['plans'];
    $contact = commercial_whatsapp('Olá! Gostaria de consultar as condições para destacar minha rádio no A7 Rádios.');
    ?>
    <header class="page-hero page-hero-commercial"><div class="shell page-hero-inner commercial-hero-copy">
        <p class="hero-label">Destaque sua emissora</p>
        <div class="page-hero-title"><h1>Sua rádio em destaque para mais ouvintes.</h1></div>
        <p class="page-hero-description">Amplie a visibilidade da sua emissora no A7 Rádios e apareça entre as rádios sugeridas na página inicial do portal.</p>
        <a class="button primary" href="#planos">Conheça os planos</a>
    </div></header>
    <div class="shell page commercial-page">
        <section class="content-section"><h2>O que sua emissora ganha</h2>
            <ul class="commercial-benefits">
                <li>Presença na seção exclusiva de rádios sugeridas.</li>
                <li>Identificação visual de destaque.</li>
                <li>Maior exposição na página inicial do portal.</li>
                <li>Contratação e renovação diretamente pelo WhatsApp.</li>
            </ul>
            <p class="commercial-rotation">Quando há mais rádios destacadas do que posições disponíveis, a exibição é rotativa. A contratação não reserva posição fixa na grade.</p>
        </section>
        <section id="planos" class="content-section"><h2>Escolha o plano ideal para sua rádio</h2>
            <?php if (!$plans): ?><p><a class="button primary" href="<?= esc_url($contact) ?>" target="_blank" rel="noopener noreferrer">Consultar condições pelo WhatsApp</a></p>
            <?php else: ?><div class="commercial-grid commercial-plan-grid">
                <?php foreach ($plans as $plan): ?>
                    <article class="commercial-card commercial-plan<?= $plan['recommended'] ? ' commercial-recommended' : '' ?>">
                        <?php if ($plan['recommended']): ?><p class="commercial-chip">★ Recomendado</p><?php endif; ?>
                        <h3><?= esc_html($plan['name']) ?></h3>
                        <p><?= esc_html($plan['description']) ?></p>
                        <p class="commercial-plan-rate"><strong class="commercial-price"><?= esc_html($plan['price']) ?></strong><br><?= esc_html($plan['duration']) ?></p>
                        <?php if ($plan['benefits']): ?><ul><?php foreach ($plan['benefits'] as $benefit): ?><li><span aria-hidden="true">✓</span><?= esc_html($benefit) ?></li><?php endforeach; ?></ul><?php endif; ?>
                        <?php $message = "Olá! Conheci os planos de destaque pelo portal A7 Rádios e tenho interesse em contratar o plano {$plan['name']}, com duração de {$plan['duration']}, no valor de {$plan['price']}. Gostaria de saber como proceder."; ?>
                        <a class="button primary" href="<?= esc_url(commercial_whatsapp($message)) ?>" target="_blank" rel="noopener noreferrer">Contratar pelo WhatsApp</a>
                    </article>
                <?php endforeach; ?>
            </div><?php endif; ?>
        </section>
        <section class="content-section"><h2>Como funciona</h2><ol class="commercial-steps">
            <li><p class="commercial-step-label">Etapa 1</p><h3>Escolha seu plano</h3><p>Selecione o período de destaque ideal para sua emissora.</p></li>
            <li><p class="commercial-step-label">Etapa 2</p><h3>Fale conosco</h3><p>Entre em contato pelo WhatsApp para combinar a contratação.</p></li>
            <li><p class="commercial-step-label">Etapa 3</p><h3>Entre em destaque</h3><p>Após a confirmação do pagamento, sua rádio receberá o destaque pelo período contratado.</p></li>
        </ol></section>
        <section class="commercial-final"><div><h2>Pronto para destacar sua rádio?</h2><p>Converse com a equipe sobre o período de destaque da sua emissora.</p></div>
            <a class="button primary" href="<?= esc_url($contact) ?>" target="_blank" rel="noopener noreferrer">Conversar pelo WhatsApp</a>
        </section>
    </div>
    <?php
}

