<?php
require __DIR__ . '/includes/funcoes.php';

$titulo = t('Política de privacidade', 'Privacy policy');
$mostrar_rodape = true;
include __DIR__ . '/includes/cabecalho.php';
?>
<main class="pagina-politica">
  <h1><?= e(t('Política de privacidade', 'Privacy policy')) ?></h1>
  <article class="caixa">
    <p><?= e(t(
        'Esta política explica como são tratados os dados pessoais quando utiliza a plataforma Conferências ISCA, cria uma conta, se inscreve numa conferência ou utiliza as funcionalidades disponíveis.',
        'This policy explains how personal data is processed when you use the ISCA Conferences platform, create an account, register for a conference, or use its features.'
    )) ?></p>

    <section>
      <h2><?= e(t('Responsável pelo tratamento', 'Data controller')) ?></h2>
      <p><?= e(t(
          'A plataforma é disponibilizada no âmbito do projeto Conferências ISCA, associado ao ISCA-UA. A entidade que organiza e gere a plataforma é responsável pelo tratamento dos dados. Para questões ou pedidos relacionados com os seus dados pessoais, contacte',
          'The platform is provided as part of the ISCA Conferences project, associated with ISCA-UA. The entity that organizes and operates the platform is responsible for processing the data. For questions or requests about your personal data, contact'
      )) ?> <a href="mailto:conf-isca@ua.pt">conf-isca@ua.pt</a>. <?= e(t(
          'A identificação formal da entidade responsável e do respetivo contacto de proteção de dados deve ser confirmada pela organização que gere a plataforma.',
          'The formal legal identity of the controller and its data protection contact should be confirmed by the organization operating the platform.'
      )) ?></p>
      <p><?= e(t('Morada de contacto: Campus Universitário de Santiago, Aveiro, Portugal.', 'Contact address: Santiago University Campus, Aveiro, Portugal.')) ?></p>
    </section>

    <section>
      <h2><?= e(t('Tratamento e recolha de dados pessoais', 'Processing and collection of personal data')) ?></h2>
      <p><?= e(t('A plataforma pode tratar as seguintes categorias de dados, conforme as funcionalidades que utilizar:', 'The platform may process the following categories of data, depending on the features you use:')) ?></p>
      <ul>
        <li><?= e(t('Dados da conta: nome, endereço de e-mail, data de nascimento, perfil de utilizador e palavra-passe guardada sob a forma de hash. A aceitação desta política também fica registada na conta.', 'Account data: name, email address, date of birth, user profile, and password stored as a hash. Acceptance of this policy is also recorded on the account.')) ?></li>
        <li><?= e(t('Dados de perfil e faturação: NIF, quando fornecido pelo utilizador.', 'Profile and billing data: tax identification number (NIF), when provided by the user.')) ?></li>
        <li><?= e(t('Dados de inscrição: conferência, bilhete, estado da inscrição, descontos e opções de participação em eventos associados.', 'Registration data: conference, ticket, registration status, discounts, and participation options for related events.')) ?></li>
        <li><?= e(t('Dados de pagamento: método, montante, estado e datas do pagamento, bem como comprovativos enviados pelo utilizador. Os comprovativos podem conter dados pessoais incluídos no próprio ficheiro.', 'Payment data: method, amount, status, and payment dates, as well as proof documents uploaded by the user. Proof files may themselves contain personal data.')) ?></li>
        <li><?= e(t('Dados de participação e cancelamento: código do bilhete, validação de entrada, conferência frequentada e informação necessária para tratar cancelamentos e reembolsos.', 'Attendance and cancellation data: ticket code, check-in, attended conference, and information needed to handle cancellations and refunds.')) ?></li>
      </ul>
    </section>

    <section>
      <h2><?= e(t('Finalidades e fundamentos para o tratamento', 'Purposes and legal bases for processing')) ?></h2>
      <ul>
        <li><?= e(t('Criar e gerir contas, autenticar utilizadores e permitir o acesso às funcionalidades — execução do serviço solicitado pelo utilizador e diligências prévias à sua utilização.', 'Creating and managing accounts, authenticating users, and providing access to features — performance of the service requested by the user and steps taken before its use.')) ?></li>
        <li><?= e(t('Gerir conferências, inscrições, bilhetes, entradas, pagamentos, cancelamentos e reembolsos — execução do serviço solicitado.', 'Managing conferences, registrations, tickets, check-ins, payments, cancellations, and refunds — performance of the requested service.')) ?></li>
        <li><?= e(t('Manter os registos financeiros e de faturação pelo período exigido — cumprimento de obrigações legais aplicáveis.', 'Keeping financial and billing records for the required period — compliance with applicable legal obligations.')) ?></li>
        <li><?= e(t('Proteger a plataforma, controlar permissões e prevenir utilizações indevidas — interesse legítimo na segurança e funcionamento do serviço.', 'Protecting the platform, managing permissions, and preventing misuse — legitimate interest in the security and operation of the service.')) ?></li>
      </ul>
      <p><?= e(t(
          'A aceitação da política é registada para documentar que o utilizador teve acesso a esta informação. Essa aceitação não substitui os fundamentos legais aplicáveis a cada finalidade.',
          'Acceptance of this policy is recorded to document that the user was given access to this information. It does not replace the legal basis applicable to each purpose.'
      )) ?></p>
    </section>

    <section>
      <h2><?= e(t('Acesso e partilha de dados', 'Access to and sharing of data')) ?></h2>
      <p><?= e(t(
          'Os dados podem ser consultados por administradores e organizadores de conferências autorizados, na medida necessária para gerir o serviço. Podem também ser tratados por fornecedores técnicos que alojem ou mantenham a plataforma, e comunicados a autoridades quando a lei o exigir. A plataforma não vende dados pessoais.',
          'Data may be accessed by authorized administrators and conference organizers to the extent needed to operate the service. Technical providers hosting or maintaining the platform may also process data, and information may be disclosed to authorities where required by law. The platform does not sell personal data.'
      )) ?></p>
      <p><?= e(t(
          'Ao carregar a fonte do Google Fonts, o navegador estabelece uma ligação ao serviço Google Fonts. Consulte a política de privacidade do Google para saber como este fornecedor trata os dados recebidos.',
          'When loading the Google Fonts font, the browser connects to Google Fonts. Please consult Google’s privacy policy for information about how that provider processes the data it receives.'
      )) ?></p>
    </section>

    <section>
      <h2><?= e(t('Conservação dos dados', 'Data retention')) ?></h2>
      <p><?= e(t(
          'Os dados da conta são mantidos enquanto a conta estiver ativa ou forem necessários para prestar o serviço. Contas sem atividade durante mais de 24 meses são anonimizadas. A anonimização remove ou substitui dados identificativos da conta, mas mantém inscrições e registos financeiros associados quando necessários para obrigações legais ou fiscais.',
          'Account data is kept while the account is active or needed to provide the service. Accounts inactive for more than 24 months are anonymized. Anonymization removes or replaces identifying account data, while associated registrations and financial records are retained where needed for legal or tax obligations.'
      )) ?></p>
      <p><?= e(t(
          'Os comprovativos de pagamento podem conter dados pessoais e são conservados juntamente com o respetivo registo financeiro durante o período necessário para analisar o pagamento e cumprir as obrigações aplicáveis. Após esse período, os dados serão eliminados ou anonimizados quando possível.',
          'Payment proofs may contain personal data and are retained with the related financial record for as long as needed to review the payment and meet applicable obligations. After that period, data will be deleted or anonymized where possible.'
      )) ?></p>
    </section>

    <section id="direitos-dos-titulares">
      <h2><?= e(t('Direitos dos titulares', 'Data subject rights')) ?></h2>
      <p><?= e(t('Nos termos da legislação aplicável, pode solicitar:', 'Under applicable law, you may request:')) ?></p>
      <ul>
        <li><?= e(t('Acesso aos seus dados pessoais e informação sobre o respetivo tratamento;', 'Access to your personal data and information about its processing;')) ?></li>
        <li><?= e(t('Retificação de dados incorretos ou incompletos;', 'Correction of inaccurate or incomplete data;')) ?></li>
        <li><?= e(t('Apagamento dos dados, quando não exista fundamento legal para os conservar;', 'Erasure of data where there is no legal basis to retain it;')) ?></li>
        <li><?= e(t('Limitação do tratamento, oposição ao tratamento ou portabilidade dos dados, quando aplicável;', 'Restriction of processing, objection to processing, or data portability, where applicable;')) ?></li>
        <li><?= e(t('Retirada do consentimento, quando o tratamento se basear nele. A retirada não afeta o tratamento efetuado anteriormente.', 'Withdrawal of consent where processing is based on it. Withdrawal does not affect processing carried out beforehand.')) ?></li>
      </ul>
      <p><?= e(t('Para exercer os seus direitos, contacte', 'To exercise your rights, contact')) ?> <a href="mailto:conf-isca@ua.pt">conf-isca@ua.pt</a>. <?= e(t(
          'Poderá também apresentar uma reclamação à Comissão Nacional de Proteção de Dados (CNPD).',
          'You may also lodge a complaint with the Portuguese Data Protection Authority (CNPD).'
      )) ?> <a href="https://www.cnpd.pt/" target="_blank" rel="noopener noreferrer">CNPD</a>.</p>
    </section>

    <section>
      <h2><?= e(t('Segurança', 'Security')) ?></h2>
      <p><?= e(t(
          'A plataforma utiliza medidas técnicas e organizativas para proteger os dados, incluindo palavras-passe guardadas sob a forma de hash, consultas parametrizadas e controlo de acesso por sessão e perfil.',
          'The platform uses technical and organizational measures to protect data, including passwords stored as hashes, parameterized queries, and session- and role-based access controls.'
      )) ?></p>
    </section>

    <p><?= e(t(
        'Esta política poderá ser atualizada quando as funcionalidades ou os tratamentos de dados forem alterados.',
        'This policy may be updated when the platform’s features or data processing activities change.'
    )) ?></p>
  </article>
</main>
<?php include __DIR__ . '/includes/rodape.php'; ?>
