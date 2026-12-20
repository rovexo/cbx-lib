<?php
defined('CB_VALID_ENTRY') or die();
/** @var $this ConfigboxViewAccountsecurity */
?>
<div <?php echo $this->getViewAttributes();?>>

	<header class="c2p-portal-head">
		<div>
			<h1 class="page-title"><?php echo hsc($this->getPageTitle());?></h1>
		</div>
		<a class="cb-link c2p-agent-back" href="<?php echo $this->urlAccount;?>"><?php echo ConfigboxStorefrontIconHelper::get('chevron-left');?><?php echo KText::_('AGENT_PAGE_BACK_TO_ACCOUNT', 'Back to my account');?></a>
	</header>

	<?php $this->renderView('content');?>

</div>
