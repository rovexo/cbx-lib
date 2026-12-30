<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Kernel;

/**
 * The part of OldPlatform that only passes calls on: each old platform method, to the contract that has it now.
 *
 * The parameters are as loose as they were in the four platform classes, so that a platform class can extend
 * OldPlatform; the values are brought into the contract's types here. What a host does not have (a contract that is
 * optional and not brought) answers with an empty value of the same type.
 *
 * A method that gets a contract comes in here. PlatformInterfacesTest names those that are missing.
 */
trait OldPlatformForwards
{
    // ---- DatabaseAccess ----------------------------------------------------------------------------------------------

    /**
     * @return DatabaseCredentials
     * @see DatabaseAccess::getDbConnectionData()
     */
    public function getDbConnectionData()
    {
        return Cbx::get(DatabaseAccess::class)->getDbConnectionData();
    }

    // ---- HostUsers ---------------------------------------------------------------------------------------------------

    /**
     * @return bool
     * @see HostUsers::logout()
     */
    public function logout()
    {
        return Cbx::get(HostUsers::class)->logout();
    }

    /**
     * @return bool
     * @see HostUsers::authenticate()
     */
    public function authenticate(mixed $username, mixed $passwordClear, mixed $secretKey = '')
    {
        return Cbx::get(HostUsers::class)->authenticate(LegacyPlatform::toString($username), LegacyPlatform::toString($passwordClear), LegacyPlatform::toString($secretKey));
    }

    /**
     * A second argument, $remember, is taken and not declared: a store's platform class may have login($username), as
     * Joomla's and Magento's had it, and PHP refuses a class whose method takes fewer than its parent's.
     *
     * @return bool
     * @see HostUsers::login()
     */
    public function login(mixed $username)
    {
        return Cbx::get(HostUsers::class)->login(LegacyPlatform::toString($username), (bool) (\func_get_args()[1] ?? false));
    }

    /**
     * @return bool
     * @see HostUsers::isLoggedIn()
     */
    public function isLoggedIn()
    {
        return Cbx::get(HostUsers::class)->isLoggedIn();
    }

    /**
     * @return int
     * @see HostUsers::getUserId()
     */
    public function getUserId()
    {
        return Cbx::get(HostUsers::class)->getUserId();
    }

    /**
     * @return string
     * @see HostUsers::getUserName()
     */
    public function getUserName(mixed $userId = null)
    {
        return Cbx::get(HostUsers::class)->getUserName($userId === null ? null : LegacyPlatform::toInt($userId));
    }

    /**
     * @return string
     * @see HostUsers::getUserFullName()
     */
    public function getUserFullName(mixed $userId = null)
    {
        return Cbx::get(HostUsers::class)->getUserFullName($userId === null ? null : LegacyPlatform::toInt($userId));
    }

    /**
     * @return string
     * @see HostUsers::getUserPasswordEncoded()
     */
    public function getUserPasswordEncoded(mixed $userId = null)
    {
        return Cbx::get(HostUsers::class)->getUserPasswordEncoded($userId === null ? null : LegacyPlatform::toInt($userId));
    }

    /**
     * @return int
     * @see HostUsers::getUserIdByUsername()
     */
    public function getUserIdByUsername(mixed $username)
    {
        return Cbx::get(HostUsers::class)->getUserIdByUsername(LegacyPlatform::toString($username));
    }

    /**
     * @return string
     * @see HostUsers::getUserTimezoneName()
     */
    public function getUserTimezoneName(mixed $userId = null)
    {
        return Cbx::get(HostUsers::class)->getUserTimezoneName($userId === null ? null : LegacyPlatform::toInt($userId));
    }

    /**
     * @return string
     * @see HostUsers::getUserOwnTimezoneName()
     */
    public function getUserOwnTimezoneName(mixed $userId = null)
    {
        return Cbx::get(HostUsers::class)->getUserOwnTimezoneName($userId === null ? null : LegacyPlatform::toInt($userId));
    }

    /**
     * @return object|false False when the host refused, as it always was here
     * @see HostUsers::registerUser()
     */
    public function registerUser(mixed $data, mixed $groupIds = [])
    {
        return Cbx::get(HostUsers::class)->registerUser(LegacyPlatform::toObject($data), LegacyPlatform::toGroupIds((array) $groupIds)) ?? false;
    }

    /**
     * @return bool
     * @see HostUsers::changeUserPassword()
     */
    public function changeUserPassword(mixed $userId, mixed $passwordClear)
    {
        return Cbx::get(HostUsers::class)->changeUserPassword(LegacyPlatform::toInt($userId), LegacyPlatform::toString($passwordClear));
    }

    /**
     * @return bool|null
     * @see HostUsers::setUserLanguage()
     */
    public function setUserLanguage(mixed $userId, mixed $languageTag)
    {
        return Cbx::get(HostUsers::class)->setUserLanguage(LegacyPlatform::toInt($userId), LegacyPlatform::toString($languageTag));
    }

    /**
     * @return bool
     * @see HostUsers::passwordsMatch()
     */
    public function passwordsMatch(mixed $passwordClear, mixed $passwordEncrypted)
    {
        return Cbx::get(HostUsers::class)->passwordsMatch(LegacyPlatform::toString($passwordClear), LegacyPlatform::toString($passwordEncrypted));
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array{ok: bool, platformUserId: int, username: string, passwordSetByHost: bool, code: ?string, message: string}
     * @see HostUsers::createPlatformUser()
     */
    public function createPlatformUser(array $data, mixed $context)
    {
        return Cbx::get(HostUsers::class)->createPlatformUser(LegacyPlatform::toRecord($data), LegacyPlatform::toString($context));
    }

    /**
     * @return array{first_name: string, last_name: string, email: string}|null
     * @see HostUsers::getUserProfile()
     */
    public function getUserProfile(mixed $userId = null)
    {
        return Cbx::get(HostUsers::class)->getUserProfile($userId === null ? null : LegacyPlatform::toInt($userId));
    }

    /**
     * @return int
     * @see HostUsers::getPlatformUserIdByEmail()
     */
    public function getPlatformUserIdByEmail(mixed $email)
    {
        return Cbx::get(HostUsers::class)->getPlatformUserIdByEmail(LegacyPlatform::toString($email));
    }

    /**
     * @return array<string, mixed>|null
     * @see HostUsers::getPlatformUserContact()
     */
    public function getPlatformUserContact(mixed $platformUserId)
    {
        return Cbx::get(HostUsers::class)->getPlatformUserContact(LegacyPlatform::toInt($platformUserId));
    }

    /**
     * @return array{registered: string, lastVisit: string, lastVisitKnown: bool}|null
     * @see HostUsers::getPlatformUserDates()
     */
    public function getPlatformUserDates(mixed $platformUserId)
    {
        return Cbx::get(HostUsers::class)->getPlatformUserDates(LegacyPlatform::toInt($platformUserId));
    }

    /**
     * @return string
     * @see HostUsers::getUserLastSignIn()
     */
    public function getUserLastSignIn(mixed $userId)
    {
        return Cbx::get(HostUsers::class)->getUserLastSignIn(LegacyPlatform::toInt($userId));
    }

    /**
     * @return list<object>
     * @see HostUsers::searchPlatformUsers()
     */
    public function searchPlatformUsers(mixed $term, mixed $limit = 30)
    {
        return Cbx::get(HostUsers::class)->searchPlatformUsers(LegacyPlatform::toString($term), LegacyPlatform::toInt($limit));
    }

    /**
     * @return list<int>|null
     * @see HostUsers::listPlatformUserIds()
     */
    public function listPlatformUserIds()
    {
        return Cbx::get(HostUsers::class)->listPlatformUserIds();
    }

    /**
     * @return bool|null
     * @see HostUsers::authenticateAccount()
     */
    public function authenticateAccount(mixed $platformUserId, mixed $passwordClear, mixed $secretKey = '')
    {
        return Cbx::get(HostUsers::class)->authenticateAccount(LegacyPlatform::toInt($platformUserId), LegacyPlatform::toString($passwordClear), LegacyPlatform::toString($secretKey));
    }

    /**
     * @return bool
     * @see HostUsers::supportsRememberedLogin()
     */
    public function supportsRememberedLogin()
    {
        return Cbx::get(HostUsers::class)->supportsRememberedLogin();
    }

    /**
     * @return void
     * @see HostUsers::actAsUser()
     */
    public function actAsUser(mixed $userId)
    {
        Cbx::get(HostUsers::class)->actAsUser(LegacyPlatform::toInt($userId));
    }

    /**
     * @return bool
     * @see HostUsers::hostSetsPasswords()
     */
    public function hostSetsPasswords()
    {
        return Cbx::get(HostUsers::class)->hostSetsPasswords();
    }

    /**
     * @return bool
     * @see HostUsers::signsInSilentAccounts()
     */
    public function signsInSilentAccounts()
    {
        return Cbx::get(HostUsers::class)->signsInSilentAccounts();
    }

    /**
     * @return bool
     * @see HostUsers::ownsCustomerRegistration()
     */
    public function ownsCustomerRegistration()
    {
        return Cbx::get(HostUsers::class)->ownsCustomerRegistration();
    }

    /**
     * @return bool
     * @see HostUsers::passwordMeetsStandards()
     */
    public function passwordMeetsStandards(mixed $password)
    {
        return Cbx::get(HostUsers::class)->passwordMeetsStandards(LegacyPlatform::toString($password));
    }

    /**
     * @return string
     * @see HostUsers::getPasswordStandardsText()
     */
    public function getPasswordStandardsText()
    {
        return Cbx::get(HostUsers::class)->getPasswordStandardsText();
    }

    /**
     * @return array<string, int>|null
     * @see HostUsers::getHostPasswordRules()
     */
    public function getHostPasswordRules()
    {
        return Cbx::get(HostUsers::class)->getHostPasswordRules();
    }

    /**
     * @return void
     * @see HostUsers::clearPlatformSignInLock()
     */
    public function clearPlatformSignInLock(mixed $platformUserId)
    {
        Cbx::get(HostUsers::class)->clearPlatformSignInLock(LegacyPlatform::toInt($platformUserId));
    }

    /**
     * @return void
     * @see HostUsers::removeOtherAccess()
     */
    public function removeOtherAccess(mixed $platformUserId)
    {
        Cbx::get(HostUsers::class)->removeOtherAccess(LegacyPlatform::toInt($platformUserId));
    }

    /**
     * @return string
     * @see HostUsers::getError()
     */
    public function getError()
    {
        return Cbx::get(HostUsers::class)->getError();
    }

    // ---- HostSettings ------------------------------------------------------------------------------------------------

    /**
     * @return string
     * @see HostSettings::getApplicationVersion()
     */
    public function getApplicationVersion()
    {
        return Cbx::get(HostSettings::class)->getApplicationVersion();
    }

    /**
     * @return string
     * @see HostSettings::getVersionShort()
     */
    public function getVersionShort()
    {
        return Cbx::get(HostSettings::class)->getVersionShort();
    }

    /**
     * @return bool
     * @see HostSettings::isDebugOn()
     */
    public function getDebug()
    {
        return Cbx::get(HostSettings::class)->isDebugOn();
    }

    /**
     * @return string
     * @see HostSettings::getSiteTimezoneName()
     */
    public function getSiteTimezoneName()
    {
        return Cbx::get(HostSettings::class)->getSiteTimezoneName();
    }

    /**
     * @return string
     * @see HostSettings::getSiteName()
     */
    public function getSiteName()
    {
        return Cbx::get(HostSettings::class)->getSiteName();
    }

    /**
     * @return object
     * @see HostSettings::getAppParameters()
     */
    public function getAppParameters()
    {
        return Cbx::get(HostSettings::class)->getAppParameters();
    }

    /**
     * @return string
     * @see HostSettings::getSecret()
     */
    public function getSecret()
    {
        return Cbx::get(HostSettings::class)->getSecret();
    }

    // ---- Messages ----------------------------------------------------------------------------------------------------

    /**
     * @return void
     * @see Messages::sendSystemMessage()
     */
    public function sendSystemMessage(mixed $text, mixed $type = null)
    {
        Cbx::get(Messages::class)->sendSystemMessage(LegacyPlatform::toString($text), LegacyPlatform::toString($type));
    }

    // ---- Urls --------------------------------------------------------------------------------------------------------

    /**
     * @return bool|null
     * @see Urls::isUrlRewritingOn()
     */
    public function isUrlRewritingOn()
    {
        return Cbx::get(Urls::class)->isUrlRewritingOn();
    }

    /**
     * @return bool
     * @see Urls::isAdminArea()
     */
    public function isAdminArea()
    {
        return Cbx::get(Urls::class)->isAdminArea();
    }

    /**
     * @return bool
     * @see Urls::isSiteArea()
     */
    public function isSiteArea()
    {
        return Cbx::get(Urls::class)->isSiteArea();
    }

    /**
     * @return string
     * @see Urls::getUrlBase()
     */
    public function getUrlBase()
    {
        return Cbx::get(Urls::class)->getUrlBase();
    }

    /**
     * @return bool
     * @see Urls::hasProductListPage()
     */
    public function hasProductListPage(mixed $listId)
    {
        return Cbx::get(Urls::class)->hasProductListPage(LegacyPlatform::toInt($listId));
    }

    /**
     * @return bool
     * @see Urls::isAddressWordTaken()
     */
    public function isAddressWordTaken(mixed $word, mixed $languageTag, mixed $recordType, mixed $recordId)
    {
        return Cbx::get(Urls::class)->isAddressWordTaken(LegacyPlatform::toString($word), LegacyPlatform::toString($languageTag), LegacyPlatform::toString($recordType), LegacyPlatform::toInt($recordId));
    }

    /**
     * @return string
     * @see Urls::getPasswordResetLink()
     */
    public function getPasswordResetLink()
    {
        return Cbx::get(Urls::class)->getPasswordResetLink();
    }

    /**
     * @return string
     * @see Urls::getPlatformLoginLink()
     */
    public function getPlatformLoginLink()
    {
        return Cbx::get(Urls::class)->getPlatformLoginLink();
    }

    /**
     * @return string
     * @see Urls::getPlatformRegisterLink()
     */
    public function getPlatformRegisterLink()
    {
        return Cbx::get(Urls::class)->getPlatformRegisterLink();
    }

    /**
     * @return string
     * @see Urls::getRoute()
     */
    public function getRoute(mixed $url, mixed $encode = true, mixed $secure = null)
    {
        return Cbx::get(Urls::class)->getRoute(LegacyPlatform::toString($url), (bool) $encode, $secure === null ? null : LegacyPlatform::toInt($secure));
    }

    /**
     * @return string
     * @see Urls::getEndpointUrl()
     */
    public function getEndpointUrl(mixed $controllerName, mixed $taskName, mixed $encode = false)
    {
        return Cbx::get(Urls::class)->getEndpointUrl(LegacyPlatform::toString($controllerName), LegacyPlatform::toString($taskName), (bool) $encode);
    }

    /**
     * @return string
     * @see Urls::getConfiguratorPageUrl()
     */
    public function getConfiguratorPageUrl(mixed $productId, mixed $pageId = 0, mixed $encode = false)
    {
        return Cbx::get(Urls::class)->getConfiguratorPageUrl(LegacyPlatform::toInt($productId), LegacyPlatform::toInt($pageId), (bool) $encode);
    }

    /**
     * @return int|null
     * @see Urls::getActiveMenuItemId()
     */
    public function getActiveMenuItemId()
    {
        return Cbx::get(Urls::class)->getActiveMenuItemId();
    }

    /**
     * @return string
     * @see Urls::getPlatformUserEditUrl()
     */
    public function getPlatformUserEditUrl(mixed $platformUserId)
    {
        return Cbx::get(Urls::class)->getPlatformUserEditUrl(LegacyPlatform::toInt($platformUserId));
    }

    /**
     * @return bool
     * @see Urls::requestUsesHttps()
     */
    public function requestUsesHttps()
    {
        return Cbx::get(Urls::class)->requestUsesHttps();
    }

    /**
     * @return string
     * @see Urls::getInstallationUrl()
     */
    public function getInstallationUrl()
    {
        return Cbx::get(Urls::class)->getInstallationUrl();
    }

    /**
     * @return string
     * @see Urls::getStorefrontRoute()
     */
    public function getStorefrontRoute(mixed $link, mixed $languageTag = '')
    {
        return Cbx::get(Urls::class)->getStorefrontRoute(LegacyPlatform::toString($link), LegacyPlatform::toString($languageTag));
    }

    /**
     * @return string
     * @see Urls::getShareableRoute()
     */
    public function getShareableRoute(mixed $url)
    {
        return Cbx::get(Urls::class)->getShareableRoute(LegacyPlatform::toString($url));
    }

    /**
     * @return string
     * @see Urls::getBackOfficeUrl()
     */
    public function getBackOfficeUrl(mixed $link)
    {
        return Cbx::get(Urls::class)->getBackOfficeUrl(LegacyPlatform::toString($link));
    }

    /**
     * @return string
     * @see Urls::getConfigurationShortLinkUrl()
     */
    public function getConfigurationShortLinkUrl(mixed $code)
    {
        return Cbx::get(Urls::class)->getConfigurationShortLinkUrl(LegacyPlatform::toString($code));
    }

    /**
     * @return bool
     * @see Urls::isPageSharedByCache()
     */
    public function isPageSharedByCache()
    {
        return Cbx::get(Urls::class)->isPageSharedByCache();
    }

    /**
     * @return string
     * @see Urls::getPlatformLoginLinkTo()
     */
    public function getPlatformLoginLinkTo(mixed $returnUrl)
    {
        return Cbx::get(Urls::class)->getPlatformLoginLinkTo(LegacyPlatform::toString($returnUrl));
    }

    /**
     * @return string
     * @see Urls::getUserListUrl()
     */
    public function getUserListUrl()
    {
        return Cbx::get(Urls::class)->getUserListUrl();
    }

    /**
     * @return string
     * @see Urls::getPermissionsUrl()
     */
    public function getPermissionsUrl()
    {
        return Cbx::get(Urls::class)->getPermissionsUrl();
    }

    /**
     * @return string
     * @see Urls::getPrivacyPolicyUrl()
     */
    public function getPrivacyPolicyUrl()
    {
        return Cbx::get(Urls::class)->getPrivacyPolicyUrl();
    }

    /**
     * @return string
     * @see Urls::getStorefrontHomeUrl()
     */
    public function getStorefrontHomeUrl()
    {
        return Cbx::get(Urls::class)->getStorefrontHomeUrl();
    }

    /**
     * @return string
     * @see Urls::getUrlAdminGuide()
     */
    public function getUrlAdminGuide()
    {
        return Cbx::get(Urls::class)->getUrlAdminGuide();
    }

    /**
     * @return list<string>
     * @see Urls::getWordsOfPageAddresses()
     */
    public function getWordsOfPageAddresses()
    {
        return Cbx::get(Urls::class)->getWordsOfPageAddresses();
    }

    /**
     * @return bool
     * @see Urls::routesEndpointAddresses()
     */
    public function routesEndpointAddresses()
    {
        return Cbx::get(Urls::class)->routesEndpointAddresses();
    }

    // ---- Mailer ------------------------------------------------------------------------------------------------------

    /**
     * @return string
     * @see Mailer::getMailerFromName()
     */
    public function getMailerFromName()
    {
        return Cbx::get(Mailer::class)->getMailerFromName();
    }

    /**
     * @return string
     * @see Mailer::getMailerFromEmail()
     */
    public function getMailerFromEmail()
    {
        return Cbx::get(Mailer::class)->getMailerFromEmail();
    }

    /**
     * @return bool
     * @see Mailer::sendEmail()
     */
    public function sendEmail(mixed $from, mixed $fromName, mixed $recipient, mixed $subject, mixed $body, mixed $isHtml = false, mixed $cc = null, mixed $bcc = null, mixed $attachmentPath = null)
    {
        return Cbx::get(Mailer::class)->sendEmail(LegacyPlatform::toString($from), LegacyPlatform::toString($fromName), LegacyPlatform::toTextOrTexts($recipient) ?? '', LegacyPlatform::toString($subject), LegacyPlatform::toString($body), (bool) $isHtml, LegacyPlatform::toTextOrTexts($cc), LegacyPlatform::toTextOrTexts($bcc), LegacyPlatform::toTextOrTexts($attachmentPath));
    }

    // ---- Paths -------------------------------------------------------------------------------------------------------

    /**
     * @return string
     * @see Paths::getTmpPath()
     */
    public function getTmpPath()
    {
        return Cbx::get(Paths::class)->getTmpPath();
    }

    /**
     * @return string
     * @see Paths::getLogPath()
     */
    public function getLogPath()
    {
        return Cbx::get(Paths::class)->getLogPath();
    }

    /**
     * @return string
     * @see Paths::getUrlBaseAssets()
     */
    public function getUrlBaseAssets()
    {
        return Cbx::get(Paths::class)->getUrlBaseAssets();
    }

    /**
     * @return string
     * @see Paths::getRootDirectory()
     */
    public function getRootDirectory()
    {
        return Cbx::get(Paths::class)->getRootDirectory();
    }

    /**
     * @return string
     * @see Paths::getComponentDir()
     */
    public function getComponentDir(mixed $componentName)
    {
        return Cbx::get(Paths::class)->getComponentDir(LegacyPlatform::toString($componentName));
    }

    /**
     * @return string
     * @see Paths::getUrlAssets()
     */
    public function getUrlAssets()
    {
        return Cbx::get(Paths::class)->getUrlAssets();
    }

    /**
     * @return string
     * @see Paths::getDirAssets()
     */
    public function getDirAssets()
    {
        return Cbx::get(Paths::class)->getDirAssets();
    }

    /**
     * @return string
     * @see Paths::getDirCache()
     */
    public function getDirCache()
    {
        return Cbx::get(Paths::class)->getDirCache();
    }

    /**
     * @return string
     * @see Paths::getDirCustomization()
     */
    public function getDirCustomization()
    {
        return Cbx::get(Paths::class)->getDirCustomization();
    }

    /**
     * @return string
     * @see Paths::getUrlCustomization()
     */
    public function getUrlCustomization()
    {
        return Cbx::get(Paths::class)->getUrlCustomization();
    }

    /**
     * @return string
     * @see Paths::getDirCustomizationSettings()
     */
    public function getDirCustomizationSettings()
    {
        return Cbx::get(Paths::class)->getDirCustomizationSettings();
    }

    /**
     * @return string
     * @see Paths::getDirCustomizationAssets()
     */
    public function getDirCustomizationAssets()
    {
        return Cbx::get(Paths::class)->getDirCustomizationAssets();
    }

    /**
     * @return string
     * @see Paths::getUrlCustomizationAssets()
     */
    public function getUrlCustomizationAssets()
    {
        return Cbx::get(Paths::class)->getUrlCustomizationAssets();
    }

    /**
     * @return string
     * @see Paths::getDirDataCustomer()
     */
    public function getDirDataCustomer()
    {
        return Cbx::get(Paths::class)->getDirDataCustomer();
    }

    /**
     * @return string
     * @see Paths::getUrlDataCustomer()
     */
    public function getUrlDataCustomer()
    {
        return Cbx::get(Paths::class)->getUrlDataCustomer();
    }

    /**
     * @return string
     * @see Paths::getDirDataStore()
     */
    public function getDirDataStore()
    {
        return Cbx::get(Paths::class)->getDirDataStore();
    }

    /**
     * @return string
     * @see Paths::getUrlDataStore()
     */
    public function getUrlDataStore()
    {
        return Cbx::get(Paths::class)->getUrlDataStore();
    }

    /**
     * @return string
     * @see Paths::getTemplateOverridePath()
     */
    public function getTemplateOverridePath(mixed $component, mixed $viewName, mixed $templateName)
    {
        return Cbx::get(Paths::class)->getTemplateOverridePath(LegacyPlatform::toString($component), LegacyPlatform::toString($viewName), LegacyPlatform::toString($templateName));
    }

    /**
     * @return string
     * @see Paths::getOldDirCustomization()
     */
    public function getOldDirCustomization()
    {
        return Cbx::get(Paths::class)->getOldDirCustomization();
    }

    /**
     * @return string
     * @see Paths::getOldDirCustomizationAssets()
     */
    public function getOldDirCustomizationAssets()
    {
        return Cbx::get(Paths::class)->getOldDirCustomizationAssets();
    }

    // ---- Languages ---------------------------------------------------------------------------------------------------

    /**
     * @return string
     * @see Languages::getLanguageTag()
     */
    public function getLanguageTag()
    {
        return Cbx::get(Languages::class)->getLanguageTag();
    }

    /**
     * @return string|null
     * @see Languages::getLanguageUrlCode()
     */
    public function getLanguageUrlCode(mixed $languageTag = null)
    {
        return Cbx::get(Languages::class)->getLanguageUrlCode($languageTag === null ? null : LegacyPlatform::toString($languageTag));
    }

    /**
     * @return array<string, object>
     * @see Languages::getLanguages()
     */
    public function getLanguages()
    {
        return Cbx::get(Languages::class)->getLanguages();
    }

    /**
     * @return string
     * @see Languages::getBackOfficeLanguageTag()
     */
    public function getBackOfficeLanguageTag()
    {
        return Cbx::get(Languages::class)->getBackOfficeLanguageTag();
    }

    // ---- Document ----------------------------------------------------------------------------------------------------

    /**
     * @return string
     * @see Document::getDocumentType()
     */
    public function getDocumentType()
    {
        return Cbx::get(Document::class)->getDocumentType();
    }

    /**
     * @return void
     * @see Document::addScript()
     */
    public function addScript(mixed $path, mixed $type = 'text/javascript', mixed $defer = false, mixed $async = false)
    {
        Cbx::get(Document::class)->addScript(LegacyPlatform::toString($path), LegacyPlatform::toString($type), (bool) $defer, (bool) $async);
    }

    /**
     * @return void
     * @see Document::addScriptDeclaration()
     */
    public function addScriptDeclaration(mixed $js, mixed $newTag = false, mixed $toBody = false)
    {
        Cbx::get(Document::class)->addScriptDeclaration(LegacyPlatform::toString($js), (bool) $newTag, (bool) $toBody);
    }

    /**
     * @return void
     * @see Document::addStylesheet()
     */
    public function addStylesheet(mixed $path, mixed $type = 'text/css', mixed $media = 'all')
    {
        Cbx::get(Document::class)->addStylesheet(LegacyPlatform::toString($path), LegacyPlatform::toString($type), LegacyPlatform::toString($media));
    }

    /**
     * @return void
     * @see Document::addStyleDeclaration()
     */
    public function addStyleDeclaration(mixed $css)
    {
        Cbx::get(Document::class)->addStyleDeclaration(LegacyPlatform::toString($css));
    }

    /**
     * @return string
     * @see Document::getAdminColorScheme()
     */
    public function getAdminColorScheme()
    {
        return Cbx::get(Document::class)->getAdminColorScheme();
    }

    /**
     * @return list<string>
     * @see Document::getHostStyleSheetUrls()
     */
    public function getHostStyleSheetUrls()
    {
        return Cbx::get(Document::class)->getHostStyleSheetUrls();
    }

    /**
     * @return string
     * @see Document::processContentModifiers()
     */
    public function processContentModifiers(mixed $text)
    {
        return Cbx::get(Document::class)->processContentModifiers(LegacyPlatform::toString($text));
    }

    /**
     * @return string
     * @see Document::renderHtmlEditor()
     */
    public function renderHtmlEditor(mixed $dataFieldKey, mixed $content, mixed $width, mixed $height, mixed $cols, mixed $rows)
    {
        return Cbx::get(Document::class)->renderHtmlEditor(LegacyPlatform::toString($dataFieldKey), LegacyPlatform::toString($content), LegacyPlatform::toString($width), LegacyPlatform::toString($height), LegacyPlatform::toInt($cols), LegacyPlatform::toInt($rows));
    }

    /**
     * @return string
     * @see Document::getGeneratorTag()
     */
    public function getGeneratorTag()
    {
        return Cbx::get(Document::class)->getGeneratorTag();
    }

    /**
     * @return void
     * @see Document::setGeneratorTag()
     */
    public function setGeneratorTag(mixed $string)
    {
        Cbx::get(Document::class)->setGeneratorTag(LegacyPlatform::toString($string));
    }

    /**
     * @return string
     * @see Document::getDocumentBase()
     */
    public function getDocumentBase()
    {
        return Cbx::get(Document::class)->getDocumentBase();
    }

    /**
     * @return void
     * @see Document::setDocumentBase()
     */
    public function setDocumentBase(mixed $string)
    {
        Cbx::get(Document::class)->setDocumentBase(LegacyPlatform::toString($string));
    }

    /**
     * @return string
     * @see Document::getDocumentTitle()
     */
    public function getDocumentTitle()
    {
        return Cbx::get(Document::class)->getDocumentTitle();
    }

    /**
     * @return void
     * @see Document::setDocumentTitle()
     */
    public function setDocumentTitle(mixed $string)
    {
        Cbx::get(Document::class)->setDocumentTitle(LegacyPlatform::toString($string));
    }

    /**
     * @return bool
     * @see Document::addToHostBreadcrumb()
     */
    public function addToHostBreadcrumb(mixed $title, mixed $url = '')
    {
        return Cbx::get(Document::class)->addToHostBreadcrumb(LegacyPlatform::toString($title), LegacyPlatform::toString($url));
    }

    /**
     * @return void
     * @see Document::setCanonicalUrl()
     */
    public function setCanonicalUrl(mixed $url)
    {
        Cbx::get(Document::class)->setCanonicalUrl(LegacyPlatform::toString($url));
    }

    /**
     * @return void
     * @see Document::setMetaTag()
     */
    public function setMetaTag(mixed $tag, mixed $content)
    {
        Cbx::get(Document::class)->setMetaTag(LegacyPlatform::toString($tag), LegacyPlatform::toString($content));
    }

    /**
     * @param array<array-key, mixed> $imports
     * @return array{map: bool, entry: bool}
     * @see Document::addScriptModules()
     */
    public function addScriptModules(array $imports, mixed $entry)
    {
        return Cbx::get(Document::class)->addScriptModules(LegacyPlatform::toStringMap($imports), LegacyPlatform::toString($entry));
    }

    // ---- BackOfficeUsers ---------------------------------------------------------------------------------------------

    /**
     * @return bool
     * @see BackOfficeUsers::isAuthorized()
     */
    public function isAuthorized(mixed $task, mixed $userId = null, mixed $minGroupId = null)
    {
        return Cbx::get(BackOfficeUsers::class)->isAuthorized(LegacyPlatform::toString($task), $userId === null ? null : LegacyPlatform::toInt($userId), $minGroupId === null ? null : LegacyPlatform::toInt($minGroupId));
    }

    /**
     * @return bool
     * @see BackOfficeUsers::platformUserEditFormIsReachable()
     */
    public function platformUserEditFormIsReachable()
    {
        return Cbx::get(BackOfficeUsers::class)->platformUserEditFormIsReachable();
    }

    /**
     * @return bool
     * @see BackOfficeUsers::userCanEditPlatformUsers()
     */
    public function userCanEditPlatformUsers()
    {
        return Cbx::get(BackOfficeUsers::class)->userCanEditPlatformUsers();
    }

    /**
     * @return bool
     * @see BackOfficeUsers::platformUserIsSuperUser()
     */
    public function platformUserIsSuperUser(mixed $platformUserId)
    {
        return Cbx::get(BackOfficeUsers::class)->platformUserIsSuperUser(LegacyPlatform::toInt($platformUserId));
    }

    /**
     * @return int
     * @see BackOfficeUsers::getBackOfficeUserId()
     */
    public function getBackOfficeUserId()
    {
        return Cbx::get(BackOfficeUsers::class)->getBackOfficeUserId();
    }

    /**
     * @return list<object>
     * @see BackOfficeUsers::getBackOfficeUsers()
     */
    public function getBackOfficeUsers()
    {
        return Cbx::get(BackOfficeUsers::class)->getBackOfficeUsers();
    }

    /**
     * @return string
     * @see BackOfficeUsers::getBackOfficeAccessLevel()
     */
    public function getBackOfficeAccessLevel(mixed $backOfficeUserId)
    {
        return Cbx::get(BackOfficeUsers::class)->getBackOfficeAccessLevel(LegacyPlatform::toInt($backOfficeUserId));
    }

    /**
     * @return bool
     * @see BackOfficeUsers::canBackOfficeUser()
     */
    public function canBackOfficeUser(mixed $capability, mixed $backOfficeUserId = null)
    {
        return Cbx::get(BackOfficeUsers::class)->canBackOfficeUser(LegacyPlatform::toString($capability), $backOfficeUserId === null ? null : LegacyPlatform::toInt($backOfficeUserId));
    }

    /**
     * @return list<string>
     * @see BackOfficeUsers::grantBackOfficeCapabilityToManagers()
     */
    public function grantBackOfficeCapabilityToManagers(mixed $capability)
    {
        return Cbx::get(BackOfficeUsers::class)->grantBackOfficeCapabilityToManagers(LegacyPlatform::toString($capability));
    }

    /**
     * @return array<string, mixed>|null
     * @see BackOfficeUsers::getBackOfficeUserContact()
     */
    public function getBackOfficeUserContact(mixed $backOfficeUserId)
    {
        return Cbx::get(BackOfficeUsers::class)->getBackOfficeUserContact(LegacyPlatform::toInt($backOfficeUserId));
    }

    /**
     * @return bool
     * @see BackOfficeUsers::backOfficeUsersAreStorefrontAccounts()
     */
    public function backOfficeUsersAreStorefrontAccounts()
    {
        return Cbx::get(BackOfficeUsers::class)->backOfficeUsersAreStorefrontAccounts();
    }

    /**
     * @return bool
     * @see BackOfficeUsers::canPlatformUser()
     */
    public function canPlatformUser(mixed $capability, mixed $platformUserId = null)
    {
        return Cbx::get(BackOfficeUsers::class)->canPlatformUser(LegacyPlatform::toString($capability), $platformUserId === null ? null : LegacyPlatform::toInt($platformUserId));
    }

    /**
     * @return list<object>
     * @see BackOfficeUsers::getPlatformUsersWithCapability()
     */
    public function getPlatformUsersWithCapability(mixed $capability)
    {
        return Cbx::get(BackOfficeUsers::class)->getPlatformUsersWithCapability(LegacyPlatform::toString($capability));
    }

    /**
     * @return bool|null
     * @see BackOfficeUsers::isCapabilityGrantedToAnyGroup()
     */
    public function isCapabilityGrantedToAnyGroup(mixed $capability)
    {
        return Cbx::get(BackOfficeUsers::class)->isCapabilityGrantedToAnyGroup(LegacyPlatform::toString($capability));
    }

    /**
     * @param array<array-key, mixed> $groupIds
     * @return list<string>
     * @see BackOfficeUsers::seedCapability()
     */
    public function seedCapability(mixed $capability, array $groupIds = [])
    {
        return Cbx::get(BackOfficeUsers::class)->seedCapability(LegacyPlatform::toString($capability), LegacyPlatform::toGroupIds($groupIds));
    }

    /**
     * @return bool|null
     * @see BackOfficeUsers::isPlatformBackOfficeUser()
     */
    public function isPlatformBackOfficeUser(mixed $platformUserId)
    {
        return Cbx::get(BackOfficeUsers::class)->isPlatformBackOfficeUser(LegacyPlatform::toInt($platformUserId));
    }

    // ---- SearchIndex -------------------------------------------------------------------------------------------------

    /**
     * @param array<array-key, mixed> $productIds
     * @return bool
     * @see SearchIndex::updateSearchIndex()
     */
    public function updateSearchIndex(array $productIds)
    {
        return $this->optional(SearchIndex::class)?->updateSearchIndex(LegacyPlatform::toInts($productIds)) ?? false;
    }

    // ---- HostCommerce ------------------------------------------------------------------------------------------------

    /**
     * @return bool
     * @see HostCommerce::hostOwnsCart()
     */
    public function hostOwnsCart()
    {
        return Cbx::get(HostCommerce::class)->hostOwnsCart();
    }

    /**
     * @return bool
     * @see HostCommerce::hostOwnsCheckout()
     */
    public function hostOwnsCheckout()
    {
        return Cbx::get(HostCommerce::class)->hostOwnsCheckout();
    }

    /**
     * @return bool
     * @see HostCommerce::hostOwnsProductPages()
     */
    public function hostOwnsProductPages()
    {
        return Cbx::get(HostCommerce::class)->hostOwnsProductPages();
    }

    /**
     * @return array<string, string>
     * @see HostCommerce::getHostCartSubmitFields()
     */
    public function getHostCartSubmitFields()
    {
        return Cbx::get(HostCommerce::class)->getHostCartSubmitFields();
    }

    /**
     * @return string
     * @see HostCommerce::getHostShopUrl()
     */
    public function getHostShopUrl()
    {
        return Cbx::get(HostCommerce::class)->getHostShopUrl();
    }

    /**
     * @return string
     * @see HostCommerce::getHostProductUrl()
     */
    public function getHostProductUrl(mixed $cbProductId)
    {
        return Cbx::get(HostCommerce::class)->getHostProductUrl(LegacyPlatform::toInt($cbProductId));
    }

    /**
     * @return list<array{label: string, url: string, language: string, default: bool}>|null
     * @see HostCommerce::getStorefrontProductUrls()
     */
    public function getStorefrontProductUrls(mixed $productId)
    {
        return Cbx::get(HostCommerce::class)->getStorefrontProductUrls(LegacyPlatform::toInt($productId));
    }

    /**
     * @return float|null
     * @see HostCommerce::getHostProductPriceNet()
     */
    public function getHostProductPriceNet(mixed $cbProductId, mixed $quantity = 1)
    {
        return Cbx::get(HostCommerce::class)->getHostProductPriceNet(LegacyPlatform::toInt($cbProductId), LegacyPlatform::toInt($quantity));
    }

    // ---- ErrorHandling -----------------------------------------------------------------------------------------------

    /**
     * @return callable|null
     * @see ErrorHandling::setErrorHandler()
     */
    public function setErrorHandler(mixed $errorHandler)
    {
        return Cbx::get(ErrorHandling::class)->setErrorHandler($errorHandler);
    }

    /**
     * @return void
     * @see ErrorHandling::restoreErrorHandler()
     */
    public function restoreErrorHandler()
    {
        Cbx::get(ErrorHandling::class)->restoreErrorHandler();
    }

    /**
     * @return void
     * @see ErrorHandling::setExceptionHandler()
     */
    public function setExceptionHandler(mixed $callable)
    {
        Cbx::get(ErrorHandling::class)->setExceptionHandler($callable);
    }

    /**
     * @return void
     * @see ErrorHandling::restoreExceptionHandler()
     */
    public function restoreExceptionHandler()
    {
        Cbx::get(ErrorHandling::class)->restoreExceptionHandler();
    }

    // ---- Csrf --------------------------------------------------------------------------------------------------------

    /**
     * @return string
     * @see Csrf::getCsrfTokenName()
     */
    public function getCsrfTokenName()
    {
        return Cbx::get(Csrf::class)->getCsrfTokenName();
    }

    /**
     * @return string
     * @see Csrf::getCsrfTokenValue()
     */
    public function getCsrfTokenValue()
    {
        return Cbx::get(Csrf::class)->getCsrfTokenValue();
    }

    // ---- HostGroups --------------------------------------------------------------------------------------------------

    /**
     * @param array<array-key, mixed> $titles
     * @return int|string
     * @see HostGroups::findPlatformGroupForRole()
     */
    public function findPlatformGroupForRole(mixed $role, array $titles)
    {
        return $this->optional(HostGroups::class)?->findPlatformGroupForRole(LegacyPlatform::toString($role), LegacyPlatform::toStrings($titles)) ?? 0;
    }

    /**
     * @return int|string
     * @see HostGroups::createPlatformGroupForRole()
     */
    public function createPlatformGroupForRole(mixed $role, mixed $title)
    {
        return $this->optional(HostGroups::class)?->createPlatformGroupForRole(LegacyPlatform::toString($role), LegacyPlatform::toString($title)) ?? 0;
    }

    /**
     * @return string
     * @see HostGroups::getPlatformGroupTitle()
     */
    public function getPlatformGroupTitle(mixed $groupId)
    {
        return $this->optional(HostGroups::class)?->getPlatformGroupTitle(LegacyPlatform::toGroupId($groupId)) ?? '';
    }

    /**
     * @return bool
     * @see HostGroups::addUserToPlatformGroup()
     */
    public function addUserToPlatformGroup(mixed $platformUserId, mixed $groupId)
    {
        return $this->optional(HostGroups::class)?->addUserToPlatformGroup(LegacyPlatform::toInt($platformUserId), LegacyPlatform::toGroupId($groupId)) ?? false;
    }

    /**
     * @return bool
     * @see HostGroups::isUserInPlatformGroup()
     */
    public function isUserInPlatformGroup(mixed $platformUserId, mixed $groupId)
    {
        return $this->optional(HostGroups::class)?->isUserInPlatformGroup(LegacyPlatform::toInt($platformUserId), LegacyPlatform::toGroupId($groupId)) ?? false;
    }

    /**
     * @return list<object>
     * @see HostGroups::listPlatformGroups()
     */
    public function listPlatformGroups()
    {
        return $this->optional(HostGroups::class)?->listPlatformGroups() ?? [];
    }

    /**
     * @return bool
     * @see HostGroups::removeUserFromPlatformGroup()
     */
    public function removeUserFromPlatformGroup(mixed $platformUserId, mixed $groupId)
    {
        return $this->optional(HostGroups::class)?->removeUserFromPlatformGroup(LegacyPlatform::toInt($platformUserId), LegacyPlatform::toGroupId($groupId)) ?? false;
    }

    /**
     * @return list<int|string>
     * @see HostGroups::getPlatformGroupIdsOfUser()
     */
    public function getPlatformGroupIdsOfUser(mixed $platformUserId)
    {
        return $this->optional(HostGroups::class)?->getPlatformGroupIdsOfUser(LegacyPlatform::toInt($platformUserId)) ?? [];
    }

    /**
     * @return array{id: int|string, title: string}|null
     * @see HostGroups::findSetupGroupParent()
     */
    public function findSetupGroupParent(mixed $role)
    {
        return $this->optional(HostGroups::class)?->findSetupGroupParent(LegacyPlatform::toString($role));
    }

    /**
     * @return int|string|null
     * @see HostGroups::getGroupIdForNewAccounts()
     */
    public function getGroupIdForNewAccounts()
    {
        return $this->optional(HostGroups::class)?->getGroupIdForNewAccounts();
    }

    /**
     * @return list<int>|null
     * @see HostGroups::getPlatformGroupMemberIds()
     */
    public function getPlatformGroupMemberIds(mixed $groupId)
    {
        return $this->optional(HostGroups::class)?->getPlatformGroupMemberIds(LegacyPlatform::toGroupId($groupId));
    }

    /**
     * @param array<array-key, mixed> $groupIds
     * @return list<string>
     * @see HostGroups::grantSiteLogin()
     */
    public function grantSiteLogin(array $groupIds)
    {
        return $this->optional(HostGroups::class)?->grantSiteLogin(LegacyPlatform::toGroupIds($groupIds)) ?? [];
    }

    /**
     * @param array<array-key, mixed> $groupIds
     * @return int|null
     * @see HostGroups::ensurePlatformAccessLevel()
     */
    public function ensurePlatformAccessLevel(mixed $title, array $groupIds, mixed $knownLevelId = 0)
    {
        return $this->optional(HostGroups::class)?->ensurePlatformAccessLevel(LegacyPlatform::toString($title), LegacyPlatform::toGroupIds($groupIds), LegacyPlatform::toInt($knownLevelId));
    }

    /**
     * @return string
     * @see HostGroups::getPlatformAccessLevelTitle()
     */
    public function getPlatformAccessLevelTitle(mixed $levelId)
    {
        return $this->optional(HostGroups::class)?->getPlatformAccessLevelTitle(LegacyPlatform::toInt($levelId)) ?? '';
    }

    // ---- StorefrontMenu ----------------------------------------------------------------------------------------------

    /**
     * @return list<string>
     * @see StorefrontMenu::getStorefrontMenuLanguages()
     */
    public function getStorefrontMenuLanguages()
    {
        return $this->optional(StorefrontMenu::class)?->getStorefrontMenuLanguages() ?? [];
    }

    /**
     * @param array<array-key, mixed> $page
     * @return bool
     * @see StorefrontMenu::storefrontMenuItemExists()
     */
    public function storefrontMenuItemExists(array $page, mixed $languageTag)
    {
        return $this->optional(StorefrontMenu::class)?->storefrontMenuItemExists(LegacyPlatform::toRecord($page), LegacyPlatform::toString($languageTag)) ?? false;
    }

    /**
     * @param array<array-key, mixed> $page
     * @return int
     * @see StorefrontMenu::setStorefrontMenuItemsVisible()
     */
    public function setStorefrontMenuItemsVisible(array $page, mixed $visible)
    {
        return $this->optional(StorefrontMenu::class)?->setStorefrontMenuItemsVisible(LegacyPlatform::toRecord($page), (bool) $visible) ?? 0;
    }

    /**
     * @param array<array-key, mixed> $page
     * @return array{ok: bool, message: string}
     * @see StorefrontMenu::createStorefrontMenuItem()
     */
    public function createStorefrontMenuItem(array $page, mixed $languageTag, mixed $title)
    {
        return $this->optional(StorefrontMenu::class)?->createStorefrontMenuItem(LegacyPlatform::toRecord($page), LegacyPlatform::toString($languageTag), LegacyPlatform::toString($title)) ?? ['ok' => false, 'message' => ''];
    }

    // ---- AccountSecurity ---------------------------------------------------------------------------------------------

    /**
     * @return array{secondFactor: bool, passkeys: bool}
     * @see AccountSecurity::getAccountSecuritySupport()
     */
    public function getAccountSecuritySupport()
    {
        return $this->optional(AccountSecurity::class)?->getAccountSecuritySupport() ?? ['secondFactor' => false, 'passkeys' => false];
    }

    /**
     * @return list<array<string, mixed>>
     * @see AccountSecurity::getSignInFactors()
     */
    public function getSignInFactors(mixed $platformUserId)
    {
        return $this->optional(AccountSecurity::class)?->getSignInFactors(LegacyPlatform::toInt($platformUserId)) ?? [];
    }

    /**
     * @return bool
     * @see AccountSecurity::needsSecondSignInStep()
     */
    public function needsSecondSignInStep(mixed $platformUserId)
    {
        return $this->optional(AccountSecurity::class)?->needsSecondSignInStep(LegacyPlatform::toInt($platformUserId)) ?? false;
    }

    /**
     * @return array{secret: string, uri: string}|array{}
     * @see AccountSecurity::startAuthenticatorSetup()
     */
    public function startAuthenticatorSetup(mixed $platformUserId, mixed $accountLabel, mixed $issuer)
    {
        return $this->optional(AccountSecurity::class)?->startAuthenticatorSetup(LegacyPlatform::toInt($platformUserId), LegacyPlatform::toString($accountLabel), LegacyPlatform::toString($issuer)) ?? [];
    }

    /**
     * @return array{ok: bool, factorId: string, backupCodes: list<string>, message: string}|array{}
     * @see AccountSecurity::confirmAuthenticatorSetup()
     */
    public function confirmAuthenticatorSetup(mixed $platformUserId, mixed $code, mixed $title)
    {
        return $this->optional(AccountSecurity::class)?->confirmAuthenticatorSetup(LegacyPlatform::toInt($platformUserId), LegacyPlatform::toString($code), LegacyPlatform::toString($title)) ?? [];
    }

    /**
     * @return list<string>
     * @see AccountSecurity::createBackupCodes()
     */
    public function createBackupCodes(mixed $platformUserId)
    {
        return $this->optional(AccountSecurity::class)?->createBackupCodes(LegacyPlatform::toInt($platformUserId)) ?? [];
    }

    /**
     * @return bool
     * @see AccountSecurity::checkSecondFactorCode()
     */
    public function checkSecondFactorCode(mixed $platformUserId, mixed $kind, mixed $code)
    {
        return $this->optional(AccountSecurity::class)?->checkSecondFactorCode(LegacyPlatform::toInt($platformUserId), LegacyPlatform::toString($kind), LegacyPlatform::toString($code)) ?? false;
    }

    /**
     * @return bool
     * @see AccountSecurity::removeSignInFactor()
     */
    public function removeSignInFactor(mixed $platformUserId, mixed $factorId)
    {
        return $this->optional(AccountSecurity::class)?->removeSignInFactor(LegacyPlatform::toInt($platformUserId), LegacyPlatform::toString($factorId)) ?? false;
    }

    /**
     * @return bool
     * @see AccountSecurity::removeAllSignInFactors()
     */
    public function removeAllSignInFactors(mixed $platformUserId)
    {
        return $this->optional(AccountSecurity::class)?->removeAllSignInFactors(LegacyPlatform::toInt($platformUserId)) ?? false;
    }

    /**
     * @return string
     * @see AccountSecurity::getPasskeyRegistrationOptions()
     */
    public function getPasskeyRegistrationOptions(mixed $platformUserId)
    {
        return $this->optional(AccountSecurity::class)?->getPasskeyRegistrationOptions(LegacyPlatform::toInt($platformUserId)) ?? '';
    }

    /**
     * @return array{ok: bool, factorId: string, message: string}|array{}
     * @see AccountSecurity::savePasskey()
     */
    public function savePasskey(mixed $platformUserId, mixed $response, mixed $title)
    {
        return $this->optional(AccountSecurity::class)?->savePasskey(LegacyPlatform::toInt($platformUserId), LegacyPlatform::toString($response), LegacyPlatform::toString($title)) ?? [];
    }

    /**
     * @return bool
     * @see AccountSecurity::renamePasskey()
     */
    public function renamePasskey(mixed $platformUserId, mixed $factorId, mixed $title)
    {
        return $this->optional(AccountSecurity::class)?->renamePasskey(LegacyPlatform::toInt($platformUserId), LegacyPlatform::toString($factorId), LegacyPlatform::toString($title)) ?? false;
    }

    /**
     * @return string
     * @see AccountSecurity::getPasskeySignInOptions()
     */
    public function getPasskeySignInOptions(mixed $platformUserId)
    {
        return $this->optional(AccountSecurity::class)?->getPasskeySignInOptions(LegacyPlatform::toInt($platformUserId)) ?? '';
    }

    /**
     * @return bool
     * @see AccountSecurity::checkPasskeySignIn()
     */
    public function checkPasskeySignIn(mixed $platformUserId, mixed $response)
    {
        return $this->optional(AccountSecurity::class)?->checkPasskeySignIn(LegacyPlatform::toInt($platformUserId), LegacyPlatform::toString($response)) ?? false;
    }

    /**
     * @return void
     * @see AccountSecurity::confirmSecondSignInStep()
     */
    public function confirmSecondSignInStep()
    {
        $this->optional(AccountSecurity::class)?->confirmSecondSignInStep();
    }

    /**
     * @return string
     * @see AccountSecurity::getSecondSignInStepUrl()
     */
    public function getSecondSignInStepUrl(mixed $returnUrl)
    {
        return $this->optional(AccountSecurity::class)?->getSecondSignInStepUrl(LegacyPlatform::toString($returnUrl)) ?? '';
    }

    /**
     * @return void
     * @see AccountSecurity::endAllSessions()
     */
    public function endAllSessions(mixed $platformUserId)
    {
        $this->optional(AccountSecurity::class)?->endAllSessions(LegacyPlatform::toInt($platformUserId));
    }

    // ---- StaffRights -------------------------------------------------------------------------------------------------

    /**
     * @return bool
     * @see StaffRights::holds()
     */
    public function staffHoldsPermission(mixed $permission, mixed $accountId)
    {
        return Cbx::get(StaffRights::class)->holds(LegacyPlatform::toString($permission), LegacyPlatform::toInt($accountId));
    }

    /**
     * @return list<StaffRole>
     * @see StaffRights::listRoles()
     */
    public function listStaffRoles()
    {
        return Cbx::get(StaffRights::class)->listRoles();
    }

    /**
     * @param array<array-key, mixed> $permissions
     * @return bool
     * @see StaffRights::saveRole()
     */
    public function saveStaffRole(mixed $roleId, array $permissions, mixed $fingerprint = '')
    {
        return Cbx::get(StaffRights::class)->saveRole(LegacyPlatform::toGroupId($roleId), LegacyPlatform::toStrings($permissions), LegacyPlatform::toString($fingerprint));
    }

    /**
     * @return int|string
     * @see StaffRights::createRole()
     */
    public function createStaffRole(mixed $title, mixed $place, mixed $onlyOwnPartners = false)
    {
        return Cbx::get(StaffRights::class)->createRole(LegacyPlatform::toString($title), LegacyPlatform::toString($place), (bool) $onlyOwnPartners);
    }

    /**
     * @return bool
     * @see StaffRights::mayEditRoles()
     */
    public function mayEditStaffRoles()
    {
        return Cbx::get(StaffRights::class)->mayEditRoles();
    }

    /**
     * @return list<int>
     * @see StaffRights::getAccountIdsWith()
     */
    public function getAccountIdsWithPermission(mixed $permission)
    {
        return Cbx::get(StaffRights::class)->getAccountIdsWith(LegacyPlatform::toString($permission));
    }

    /**
     * @return bool
     * @see StaffRights::renameRole()
     */
    public function renameStaffRole(mixed $roleId, mixed $title)
    {
        return Cbx::get(StaffRights::class)->renameRole(LegacyPlatform::toGroupId($roleId), LegacyPlatform::toString($title));
    }

    /**
     * @return list<StaffPerson>
     * @see StaffRights::listPeople()
     */
    public function listStaffPeople()
    {
        return Cbx::get(StaffRights::class)->listPeople();
    }

    /**
     * @return ?StaffPerson
     * @see StaffRights::getPerson()
     */
    public function getStaffPerson(mixed $accountId)
    {
        return Cbx::get(StaffRights::class)->getPerson(LegacyPlatform::toInt($accountId));
    }

    /**
     * @return bool
     * @see StaffRights::mayEditPeople()
     */
    public function mayEditStaffPeople()
    {
        return Cbx::get(StaffRights::class)->mayEditPeople();
    }

    /**
     * @param array<array-key, mixed> $roleIds
     * @return bool
     * @see StaffRights::setRoles()
     */
    public function setStaffRoles(mixed $accountId, array $roleIds, mixed $fingerprint = '')
    {
        return Cbx::get(StaffRights::class)->setRoles(LegacyPlatform::toInt($accountId), LegacyPlatform::toGroupIds($roleIds), LegacyPlatform::toString($fingerprint));
    }

    /**
     * @return bool
     * @see StaffRights::hasOneRolePerPerson()
     */
    public function staffHaveOneRole()
    {
        return Cbx::get(StaffRights::class)->hasOneRolePerPerson();
    }

    /**
     * @param array<array-key, mixed> $roleIds
     * @return int|string
     * @see StaffRights::combineRoles()
     */
    public function combineStaffRoles(array $roleIds, mixed $title)
    {
        return Cbx::get(StaffRights::class)->combineRoles(LegacyPlatform::toGroupIds($roleIds), LegacyPlatform::toString($title));
    }

    /**
     * @return bool
     * @see StaffRights::asksForPassword()
     */
    public function staffRolesAskForPassword()
    {
        return Cbx::get(StaffRights::class)->asksForPassword();
    }

    /**
     * @return bool
     * @see StaffRights::confirmPassword()
     */
    public function confirmStaffPassword(mixed $password)
    {
        return Cbx::get(StaffRights::class)->confirmPassword(LegacyPlatform::toString($password));
    }

    /**
     * @return string
     * @see StaffRights::getRoleUrl()
     */
    public function getStaffRoleUrl(mixed $roleId)
    {
        return Cbx::get(StaffRights::class)->getRoleUrl(LegacyPlatform::toGroupId($roleId));
    }

    /**
     * @return string
     * @see StaffRights::getPersonUrl()
     */
    public function getStaffPersonUrl(mixed $accountId)
    {
        return Cbx::get(StaffRights::class)->getPersonUrl(LegacyPlatform::toInt($accountId));
    }

    /**
     * @return bool
     * @see StaffRights::mayAddPeople()
     */
    public function mayAddStaffPeople(mixed $accountId)
    {
        return Cbx::get(StaffRights::class)->mayAddPeople(LegacyPlatform::toInt($accountId));
    }

    /**
     * @return int
     * @see StaffRights::findAccount()
     */
    public function findStaffAccount(mixed $email, mixed $forBackOffice)
    {
        return Cbx::get(StaffRights::class)->findAccount(LegacyPlatform::toString($email), (bool) $forBackOffice);
    }

    /**
     * @return int
     * @see StaffRights::makeAccount()
     */
    public function makeStaffAccount(mixed $email, mixed $firstName, mixed $lastName, mixed $languageTag, mixed $password, mixed $forBackOffice, mixed $knownId = 0)
    {
        return Cbx::get(StaffRights::class)->makeAccount(LegacyPlatform::toString($email), LegacyPlatform::toString($firstName), LegacyPlatform::toString($lastName), LegacyPlatform::toString($languageTag), LegacyPlatform::toString($password), (bool) $forBackOffice, LegacyPlatform::toInt($knownId));
    }

    /**
     * @return bool
     * @see StaffRights::signsInToWebsite()
     */
    public function staffSignInToWebsite(mixed $accountId)
    {
        return Cbx::get(StaffRights::class)->signsInToWebsite(LegacyPlatform::toInt($accountId));
    }

    /**
     * @return string
     * @see StaffRights::getBackOfficeUrl()
     */
    public function getStaffBackOfficeUrl(mixed $page = '')
    {
        return Cbx::get(StaffRights::class)->getBackOfficeUrl(LegacyPlatform::toString($page));
    }

    /**
     * @return bool
     * @see StaffRights::mayChangeAccount()
     */
    public function mayChangeStaffAccount(mixed $accountId, mixed $otherAccountId)
    {
        return Cbx::get(StaffRights::class)->mayChangeAccount(LegacyPlatform::toInt($accountId), LegacyPlatform::toInt($otherAccountId));
    }

    /**
     * @return array<string, list<string>>
     * @see StaffRights::convertFromBefore()
     */
    public function convertStaffRights(mixed $managersDecideRequests, mixed $managersReleasePrices, mixed $sellsWithCommerce = true)
    {
        return Cbx::get(StaffRights::class)->convertFromBefore((bool) $managersDecideRequests, (bool) $managersReleasePrices, (bool) $sellsWithCommerce);
    }

    // ---- BackOfficeSignIn --------------------------------------------------------------------------------------------

    /**
     * @return array{outcome: string, userId: int}|array{}
     * @see BackOfficeSignIn::checkBackOfficePassword()
     */
    public function checkBackOfficePassword(mixed $userName, mixed $password)
    {
        return $this->optional(BackOfficeSignIn::class)?->checkBackOfficePassword(LegacyPlatform::toString($userName), LegacyPlatform::toString($password)) ?? [];
    }

    /**
     * @return array{needed: bool, ways: list<string>}|array{}
     * @see BackOfficeSignIn::getBackOfficeSecondStep()
     */
    public function getBackOfficeSecondStep(mixed $userId)
    {
        return $this->optional(BackOfficeSignIn::class)?->getBackOfficeSecondStep(LegacyPlatform::toInt($userId)) ?? [];
    }

    /**
     * @return bool
     * @see BackOfficeSignIn::checkBackOfficeCode()
     */
    public function checkBackOfficeCode(mixed $userId, mixed $way, mixed $code)
    {
        return $this->optional(BackOfficeSignIn::class)?->checkBackOfficeCode(LegacyPlatform::toInt($userId), LegacyPlatform::toString($way), LegacyPlatform::toString($code)) ?? false;
    }

    /**
     * @return array{options: string, challenge: string}|array{}
     * @see BackOfficeSignIn::getBackOfficeKeyRequest()
     */
    public function getBackOfficeKeyRequest(mixed $userId)
    {
        return $this->optional(BackOfficeSignIn::class)?->getBackOfficeKeyRequest(LegacyPlatform::toInt($userId)) ?? [];
    }

    /**
     * @return bool
     * @see BackOfficeSignIn::checkBackOfficeKey()
     */
    public function checkBackOfficeKey(mixed $userId, mixed $answer, mixed $challenge)
    {
        return $this->optional(BackOfficeSignIn::class)?->checkBackOfficeKey(LegacyPlatform::toInt($userId), LegacyPlatform::toString($answer), LegacyPlatform::toString($challenge)) ?? false;
    }

    /**
     * @return string
     * @see BackOfficeSignIn::getBackOfficeUserMark()
     */
    public function getBackOfficeUserMark(mixed $userId)
    {
        return $this->optional(BackOfficeSignIn::class)?->getBackOfficeUserMark(LegacyPlatform::toInt($userId)) ?? '';
    }

    /**
     * @return void
     * @see BackOfficeSignIn::workAsBackOfficeUser()
     */
    public function workAsBackOfficeUser(mixed $userId)
    {
        $this->optional(BackOfficeSignIn::class)?->workAsBackOfficeUser(LegacyPlatform::toInt($userId));
    }

    // ---- HostOrders --------------------------------------------------------------------------------------------------

    /**
     * @return bool
     * @see HostOrders::fillHostCart()
     */
    public function fillHostCart(mixed $cbCartId)
    {
        return $this->optional(HostOrders::class)?->fillHostCart(LegacyPlatform::toInt($cbCartId)) ?? false;
    }

    /**
     * @return string
     * @see HostOrders::getHostCartUrl()
     */
    public function getHostCartUrl()
    {
        return $this->optional(HostOrders::class)?->getHostCartUrl() ?? '';
    }

    /**
     * @return object|null
     * @see HostOrders::getPunchoutHostCart()
     */
    public function getPunchoutHostCart()
    {
        return $this->optional(HostOrders::class)?->getPunchoutHostCart();
    }

    /**
     * @return void
     * @see HostOrders::checkHostOrderForQuote()
     */
    public function checkHostOrderForQuote(mixed $quoteId, mixed $partyId)
    {
        $this->optional(HostOrders::class)?->checkHostOrderForQuote(LegacyPlatform::toInt($quoteId), LegacyPlatform::toInt($partyId));
    }

    /**
     * @return array<string, mixed>
     * @see HostOrders::previewHostOrder()
     */
    public function previewHostOrder(mixed $quote, mixed $lines, mixed $partyId)
    {
        return $this->optional(HostOrders::class)?->previewHostOrder(LegacyPlatform::toObject($quote), \is_array($lines) ? LegacyPlatform::toObjects($lines) : null, LegacyPlatform::toInt($partyId)) ?? [];
    }

    /**
     * @return int
     * @see HostOrders::placeHostOrderForQuote()
     */
    public function placeHostOrderForQuote(mixed $quoteId, mixed $partyId)
    {
        return $this->optional(HostOrders::class)?->placeHostOrderForQuote(LegacyPlatform::toInt($quoteId), LegacyPlatform::toInt($partyId)) ?? 0;
    }

    /**
     * @return array<string, mixed>|null
     * @see HostOrders::getHostOrderAccount()
     */
    public function getHostOrderAccount()
    {
        return $this->optional(HostOrders::class)?->getHostOrderAccount();
    }

    /**
     * @return void
     * @see HostOrders::updateHostOrder()
     */
    public function updateHostOrder(mixed $hostOrderRef, mixed $update)
    {
        $this->optional(HostOrders::class)?->updateHostOrder(LegacyPlatform::toString($hostOrderRef), LegacyPlatform::toObject($update));
    }

    /**
     * @return void
     * @see HostOrders::cancelHostOrder()
     */
    public function cancelHostOrder(mixed $hostOrderRef)
    {
        $this->optional(HostOrders::class)?->cancelHostOrder(LegacyPlatform::toString($hostOrderRef));
    }

    /**
     * @return string
     * @see HostOrders::getHostOrderAdminUrl()
     */
    public function getHostOrderAdminUrl(mixed $hostOrderRef)
    {
        return $this->optional(HostOrders::class)?->getHostOrderAdminUrl(LegacyPlatform::toString($hostOrderRef)) ?? '';
    }

    /**
     * @return array<string, mixed>|null
     * @see HostOrders::getHostOrderCharges()
     */
    public function getHostOrderCharges(mixed $hostOrderRef)
    {
        return $this->optional(HostOrders::class)?->getHostOrderCharges(LegacyPlatform::toString($hostOrderRef));
    }

    /**
     * @param array<array-key, mixed> $hostOrderRefs
     * @return array<string, array<string, mixed>>
     * @see HostOrders::getHostOrderChargesByRef()
     */
    public function getHostOrderChargesByRef(array $hostOrderRefs)
    {
        return $this->optional(HostOrders::class)?->getHostOrderChargesByRef(LegacyPlatform::toStrings($hostOrderRefs)) ?? [];
    }

    /**
     * @return array<string, mixed>|null
     * @see HostOrders::getHostOrderInvoice()
     */
    public function getHostOrderInvoice(mixed $hostOrderRef)
    {
        return $this->optional(HostOrders::class)?->getHostOrderInvoice(LegacyPlatform::toString($hostOrderRef));
    }

    /**
     * @return object|null
     * @see HostOrders::getHostOrderKpis()
     */
    public function getHostOrderKpis(mixed $since30, mixed $since60)
    {
        return $this->optional(HostOrders::class)?->getHostOrderKpis(LegacyPlatform::toString($since30), LegacyPlatform::toString($since60));
    }

    /**
     * @return array<int, int>
     * @see HostOrders::getHostOrderWeeklyCounts()
     */
    public function getHostOrderWeeklyCounts(mixed $since)
    {
        return $this->optional(HostOrders::class)?->getHostOrderWeeklyCounts(LegacyPlatform::toString($since)) ?? [];
    }

    /**
     * @return list<object>
     * @see HostOrders::getHostRecentOrders()
     */
    public function getHostRecentOrders(mixed $limit)
    {
        return $this->optional(HostOrders::class)?->getHostRecentOrders(LegacyPlatform::toInt($limit)) ?? [];
    }

    /**
     * @return array<string, string>
     * @see HostOrders::getHostAgentPaymentMethods()
     */
    public function getHostAgentPaymentMethods()
    {
        return $this->optional(HostOrders::class)?->getHostAgentPaymentMethods() ?? [];
    }

    /**
     * @return array<string, string>
     * @see HostOrders::getHostAgentShippingMethods()
     */
    public function getHostAgentShippingMethods()
    {
        return $this->optional(HostOrders::class)?->getHostAgentShippingMethods() ?? [];
    }

    /**
     * @return array<string, string>
     * @see HostOrders::getUploadDocumentSources()
     */
    public function getUploadDocumentSources()
    {
        return $this->optional(HostOrders::class)?->getUploadDocumentSources() ?? [];
    }

    // ---- HostTaxes ---------------------------------------------------------------------------------------------------

    /**
     * @return bool
     * @see HostTaxes::isSoldAs()
     */
    public function isHostProductOf(mixed $hostProductId, mixed $cbProductId)
    {
        return $this->optional(HostTaxes::class)?->isSoldAs(LegacyPlatform::toInt($hostProductId), LegacyPlatform::toInt($cbProductId)) ?? false;
    }

    /**
     * @return float|null
     * @see HostTaxes::getTaxRateOf()
     */
    public function getHostProductTaxRate(mixed $hostProductId)
    {
        return $this->optional(HostTaxes::class)?->getTaxRateOf(LegacyPlatform::toInt($hostProductId));
    }

    // ---- SampleData --------------------------------------------------------------------------------------------------

    /**
     * @return bool
     * @see SampleData::isDemoSite()
     */
    public function sampleDataIsDemoSite()
    {
        return $this->optional(SampleData::class)?->isDemoSite() ?? false;
    }

    /**
     * @return void
     * @see SampleData::afterProduct()
     */
    public function sampleDataAfterProduct(mixed $productId, mixed $sku, mixed $entry, mixed $isNew)
    {
        $this->optional(SampleData::class)?->afterProduct(LegacyPlatform::toInt($productId), LegacyPlatform::toString($sku), LegacyPlatform::toRecord((array) $entry), (bool) $isNew);
    }

    /**
     * @return void
     * @see SampleData::afterCatalog()
     */
    public function sampleDataAfterCatalog(mixed $productIds, mixed $listIds, mixed $layer)
    {
        $this->optional(SampleData::class)?->afterCatalog(\array_map(LegacyPlatform::toInt(...), (array) $productIds), \array_map(LegacyPlatform::toInt(...), (array) $listIds), LegacyPlatform::toString($layer));
    }

    /**
     * @return void
     * @see SampleData::afterSeed()
     */
    public function sampleDataAfterSeed(mixed $report)
    {
        $this->optional(SampleData::class)?->afterSeed(LegacyPlatform::toRecord((array) $report));
    }

    /**
     * @return int|null
     * @see SampleData::findPlatformUserId()
     */
    public function sampleDataFindPlatformUserId(mixed $email)
    {
        return $this->optional(SampleData::class)?->findPlatformUserId(LegacyPlatform::toString($email));
    }

    /**
     * @return bool|null
     * @see SampleData::changeUserEmail()
     */
    public function sampleDataChangeUserEmail(mixed $platformUserId, mixed $oldEmail, mixed $newEmail)
    {
        return $this->optional(SampleData::class)?->changeUserEmail(LegacyPlatform::toInt($platformUserId), LegacyPlatform::toString($oldEmail), LegacyPlatform::toString($newEmail));
    }

    /**
     * @return int
     * @see SampleData::createHostOrder()
     */
    public function createHostOrderForSeed(int $quoteId, string $status, bool $paid, string $date)
    {
        return $this->optional(SampleData::class)?->createHostOrder(LegacyPlatform::toInt($quoteId), LegacyPlatform::toString($status), (bool) $paid, LegacyPlatform::toString($date)) ?? 0;
    }

    // ---- TestPaths ---------------------------------------------------------------------------------------------------

    /**
     * @return string
     * @see TestPaths::getAiMockPath()
     */
    public function getAiMockPath()
    {
        return $this->optional(TestPaths::class)?->getAiMockPath() ?? '';
    }

    /**
     * @return string
     * @see TestPaths::getLicenceMockPath()
     */
    public function getLicenceMockPath()
    {
        return $this->optional(TestPaths::class)?->getLicenceMockPath() ?? '';
    }

    /**
     * @return string
     * @see TestPaths::getViesMockPath()
     */
    public function getViesMockPath()
    {
        return $this->optional(TestPaths::class)?->getViesMockPath() ?? '';
    }

    /**
     * @return string
     * @see TestPaths::getTestReceiverPath()
     */
    public function getTestReceiverPath()
    {
        return $this->optional(TestPaths::class)?->getTestReceiverPath() ?? '';
    }

    // ---- What only asks whether, or says the same in another form, and the head of the response ----

    /**
     * Inside a task its response takes the status, and the host's delivery reads it from there.
     *
     * @return void
     */
    public function setResponseStatus(mixed $code)
    {
        $status = LegacyPlatform::toInt($code);
        $pending = Cbx::get(Kernel::class)->getPendingResponse();

        if ($pending !== null) {
            $pending->setStatus($status);
        } else {
            Cbx::get(ResponseHead::class)->setResponseStatus($status);
        }
    }

    /**
     * @return void
     */
    public function setResponseHeader(mixed $name, mixed $value)
    {
        $name = LegacyPlatform::toString($name);
        $value = LegacyPlatform::toString($value);
        $pending = Cbx::get(Kernel::class)->getPendingResponse();

        if ($pending !== null) {
            $pending->setHeader($name, $value);
        } else {
            Cbx::get(ResponseHead::class)->setResponseHeader($name, $value);
        }
    }

    /**
     * @return void
     */
    public function setDocumentMimeType(mixed $mime)
    {
        $mimeType = LegacyPlatform::toString($mime);
        $pending = Cbx::get(Kernel::class)->getPendingResponse();

        if ($pending !== null) {
            $pending->setContentType($mimeType);
        } else {
            Cbx::get(ResponseHead::class)->setDocumentMimeType($mimeType);
        }
    }

    /**
     * @return void
     */
    public function markResponsePrivate()
    {
        $pending = Cbx::get(Kernel::class)->getPendingResponse();

        if ($pending !== null) {
            $pending->setHeader('Cache-Control', 'private, no-store');
        } else {
            Cbx::get(ResponseHead::class)->markResponsePrivate();
        }
    }

    /**
     * @return string The name of the site's time zone
     */
    public function getConfigOffset()
    {
        return Cbx::get(HostSettings::class)->getSiteTimezoneName();
    }

    /**
     * @return list<string> What went wrong the last time an account was made or changed
     */
    public function getErrors()
    {
        $error = Cbx::get(HostUsers::class)->getError();

        return ($error !== '') ? [$error] : [];
    }

    /**
     * @return bool
     */
    public function supportsPlatformGroupSetup()
    {
        return Cbx::container()->has(HostGroups::class);
    }

    /**
     * @return bool
     */
    public function supportsSearchIndex()
    {
        return Cbx::container()->has(SearchIndex::class);
    }
}
