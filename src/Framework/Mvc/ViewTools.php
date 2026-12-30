<?php

namespace Rovexo\CbxCore\Framework\Mvc;

use KRequest;
use KSession;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\ViewTools as KenedoViewHelper;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function ceil;
use function count;
use function in_array;
use function intval;
use function is_scalar;
use function ob_get_clean;
use function ob_start;
use function strlen;
use function substr;

#[LegacyName('KenedoViewHelper')]
class ViewTools {
	
	public static $messages = array();

	/**
	 * @param KenedoProperty[] $properties
	 * @return null
	 */
	static function getGroupingKey($properties) {
		$groupKey = NULL;

		if (empty($properties)) {
			return $groupKey;
		}

		foreach ($properties as $property) {
			if ($property->getPropertyDefinition('type') == 'ordering') {
				$groupKey = $property->getPropertyDefinition('group');
				break;
			}
		}
		return $groupKey;
	}

	/**
	 * @param object[] $records
	 * @param KenedoProperty[] $properties
	 * @param array[] $orderingInfoItems
	 * @return bool
	 */
	static function canSortItems($records, $properties, $orderingInfoItems) {

		foreach ($properties as $property) {
			if ($property->getPropertyDefinition('type') == 'ordering') {

				if ($property->getPropertyDefinition('disableSortable', false)) {
					return false;
				}

				$foundIt = false;

				foreach ($orderingInfoItems as $orderingInfoItem) {
					if ($property->propertyName == $orderingInfoItem['propertyName']) {
						$foundIt = true;
					}
				}
				return $foundIt;

			}
		}

		return false;

	}
	
	static function clearMessages() {
		self::$messages = array();
	}
	
	static function addMessage($text, $type = 'notice') {
		self::$messages[$type][] = $text;
	}
	
	static function getMessages($type = NULL) {
		
		if (!$type) {
			return self::$messages;
		}
		elseif(isset(self::$messages[$type])) {
			return self::$messages[$type];
		}
		else {
			return array();
		}
	}
	
	static function getState($path, $default = NULL) {
		return KSession::get('KenedoView.'.$path,$default);
	}
	
	static function setState($path, $value) {
		KSession::set('KenedoView.'.$path,$value);
	}

	static function unsetState($path) {
		KSession::delete('KenedoView.'.$path);
	}
	
	static function getUpdatedState($path, $requestKey, $defaultValue = NULL, $sanitationType = 'int') {
		$requestState = KRequest::getVar($requestKey, null, 'METHOD', $sanitationType);
		if ($requestState !== NULL) {
			self::setState($path, $requestState);
		}
		
		$state = self::getState($path, $defaultValue);
		return $state;
		
	}

	static function renderTaskItems($taskItems, $listOrForm = 'form') {

		if (!$taskItems) {
			return '';
		}

		// .trigger-* are the JS event hooks (never remove, never style). The btn classes are BS5 styling.
		$triggerClass = ($listOrForm == 'form') ? 'trigger-kenedo-form-task' : 'trigger-kenedo-list-task';

		// Build the buttons as a single string with no inter-tag whitespace, so the
		// emitted HTML is minimal (template indentation would otherwise leak dozens of
		// whitespace-only text nodes between the buttons - harmless to the flex layout,
		// but not minimal).
		$buttons = '';
		foreach ($taskItems as $task) {
			$btnClasses = $triggerClass.' btn '.((!empty($task['primary'])) ? 'btn-primary' : 'btn-outline-secondary');
			// A task may name a class of its own - a hook for the screen's script and its tests.
			if (!empty($task['class'])) {
				$btnClasses .= ' '.$task['class'];
			}
			if (!empty($task['link'])) {
				// A real navigation link stays an <a> (correct semantics for navigation), styled as a button.
				$buttons .= '<a href="'.$task['link'].'" class="'.hsc($btnClasses).'">'.hsc($task['title']).'</a>';
			}
			else {
				// An action task is a real <button>. type="button" so it never triggers native form submission -
				// the click handler runs the task via AJAX (see kenedo.js onFormTaskButtonClicked / onListTaskButtonClicked).
				$actionClass = $btnClasses.(!empty($task['non-ajax']) ? ' non-ajax' : '');
				$buttons .= '<button type="button" data-task="'.hsc($task['task']).'" class="'.hsc($actionClass).'">'.hsc($task['title']).'</button>';
			}
		}

		return '<div class="cb-task-buttons">'.$buttons.'</div>';
	}

	/**
	 * Adds the Filters button to a list toolbar's task buttons (or makes a button row for it). The list's
	 * filters then render with .cb-filters--collapsible and stay folded until the button opens them;
	 * admin.js keeps the choice per list (localStorage), kenedo.js carries it over a list refresh.
	 * Filters in use (.cb-filters--active) always show, and the button is marked.
	 *
	 * @param string $taskButtonsHtml What renderTaskItems() returned, possibly ''
	 * @param bool   $hasActiveFilter Whether any of the list's filters has a value
	 * @return string
	 */
	static function addFilterToggle($taskButtonsHtml, $hasActiveFilter) {

		$toggleHtml = '<button type="button" class="btn btn-outline-secondary cb-filters-toggle trigger-toggle-list-filters'.($hasActiveFilter ? ' cb-filters-toggle--in-use' : '').'" aria-expanded="false">'
			.'<span class="fa fa-filter" aria-hidden="true"></span> '.hsc(KText::_('LIST_FILTERS_TOGGLE')).'</button>';

		if ($taskButtonsHtml === '') {
			return '<div class="cb-task-buttons">'.$toggleHtml.'</div>';
		}

		return substr($taskButtonsHtml, 0, -strlen('</div>')).$toggleHtml.'</div>';

	}

	/**
	 * Whether a list filter value means "filtering": anything but none or a dropdown's "all" (Kenedo's
	 * dropdown filters use 'all' for no filter; a 0 can be a real choice, e.g. unpublished).
	 *
	 * @param mixed $value
	 * @return bool
	 */
	static function isFilterValueInUse($value) {
		if (!is_scalar($value)) {
			return false;
		}
		return !in_array((string) $value, array('', 'all'), true);
	}

	/**
	 * A state as a badge - the one way lists and records show one (KenedoPropertyDropdown's `badges`).
	 *
	 * @param string $kind     Bootstrap's: primary | secondary | success | danger | warning | info
	 * @param string $label    As is, escaped here
	 * @param string $cssClass More classes
	 * @return string HTML
	 */
	static function getBadgeHtml($kind, $label, $cssClass = '') {
		return '<span class="badge text-bg-'.hsc($kind).($cssClass !== '' ? ' '.hsc($cssClass) : '').'">'.hsc($label).'</span>';
	}

	/**
	 * What a list without rows says in their place: that nothing matches its filters, with a way to lift
	 * them, or that there is nothing here yet.
	 *
	 * @param bool   $isFiltered Whether a filter the reader can lift narrows the list
	 * @param string $resetUrl   The address that lifts them, for a list filtered by controls of its own;
	 *                           '' = the list's own filters, which kenedo.js empties (resetListFilters)
	 * @return string HTML
	 */
	static function getEmptyListHtml($isFiltered, $resetUrl = '') {

		ob_start();
		?>
		<div class="cb-list-empty<?php echo $isFiltered ? ' cb-list-empty--filtered' : '';?>">
			<p class="cb-list-empty-text"><?php echo $isFiltered ? KText::_('LIST_EMPTY_FILTERED', 'Nothing matches these filters.') : KText::_('LIST_EMPTY', 'Nothing here yet.');?></p>
			<?php if ($isFiltered && $resetUrl !== '') { ?>
				<a class="btn btn-sm btn-outline-secondary cb-list-empty-reset" href="<?php echo hsc($resetUrl);?>"><?php echo KText::_('LIST_FILTERS_RESET', 'Reset filters');?></a>
			<?php } elseif ($isFiltered) { ?>
				<button type="button" class="btn btn-sm btn-outline-secondary cb-list-empty-reset trigger-reset-list-filters"><?php echo KText::_('LIST_FILTERS_RESET', 'Reset filters');?></button>
			<?php } ?>
		</div>
		<?php
		return ob_get_clean();

	}

    /**
     * @param $itemCount
     * @param $listInfo
     * @return false|string
     * @depecated Use getListPagination instead
     */
    static function getListingPagination ($itemCount, $listInfo) {
        return self::getListPagination($itemCount, $listInfo);
    }

    /**
     * @param int $itemCount
     * @param int[] $listInfo Keys are limit and start
     * @return string
     */
	static function getListPagination ($itemCount, $listInfo) {
		
		if ($listInfo['limit']) {
			$numPages = ceil( $itemCount / $listInfo['limit'] );
		}
		else {
			$numPages = 1;
		}
		
		$pagination = '';
		
		if ($itemCount > 5) {
		
			$items = array(5,10,15,20,25,30,50,100,0);
			$selected = $listInfo['limit'];
			
			ob_start();
			?>
			<div class="cb-pagination-limit">
				<label class="form-label"><?php echo KText::_('Items per page');?></label>
				<select class="form-select cb-pagination-limit-select">
					<?php foreach ($items as $item) { ?>
						<option value="<?php echo (int)$item;?>" <?php echo ($item == $selected) ? 'selected="selected"' : '';?>><?php echo (empty($item)) ? KText::_('All') : (int)$item;?></option>
					<?php } ?>
				</select>
			</div>
			<?php
			$pagination = ob_get_clean();
		}

		$pageLinks = array();
		for ($i = 0; $i < $numPages; $i++) {
			$pageLinks[] = array('start'=>$i * $listInfo['limit'], 'page'=>$i + 1);
		}

		if (count($pageLinks) > 1) {
			ob_start();
			?>
			<nav class="cb-pagination-pages" aria-label="<?php echo hsc(KText::_('Go to page'));?>">
				<ul class="pagination">
					<?php foreach ($pageLinks as $pageLink) { ?>
						<li class="page-item<?php echo ($pageLink['start'] == $listInfo['start']) ? ' active':'';?>">
							<a class="page-link trigger-change-page" data-start="<?php echo intval($pageLink['start']);?>"><?php echo intval($pageLink['page']);?></a>
						</li>
					<?php } ?>
				</ul>
			</nav>
			<?php
			$pagination .= ob_get_clean();
		}
		
		return $pagination;
		
		
	}

}