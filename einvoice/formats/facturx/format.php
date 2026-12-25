<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ZUGFeRD 2.x / Factur-X 1.0, profile EN 16931 (COMFORT): the CII XML inside the invoice PDF, which becomes a PDF/A-3
 * with the attachment factur-x.xml and the Factur-X XMP metadata. One file that people read and software reads.
 */
class ConfigboxEInvoiceFormatFacturx extends ConfigboxEInvoiceCii {

	public $key = 'facturx';

	public function getLabel() {
		return KText::_('EINVOICE_FORMAT_FACTURX', 'ZUGFeRD 2.3 / Factur-X (PDF with the XML inside)');
	}

	public function getDescription() {
		return KText::_('EINVOICE_FORMAT_FACTURX_DESCRIPTION', 'A PDF with the data inside. Works for every buyer; meets the German duty from 2027.');
	}

	public function getShortLabel() {
		return 'ZUGFeRD';
	}

	public function getGuidelineId() {
		return 'urn:cen.eu:en16931:2017';
	}

	public function isEmbedded() {
		return true;
	}

	public function getFileName(array $data) {
		return 'factur-x.xml';
	}

	public function getMimeType() {
		return 'text/xml';
	}

	/**
	 * The Factur-X extension schema of the XMP metadata (Factur-X 1.0, section 6.2.2), with its PDF/A description.
	 */
	public function getXmpRdf(array $data) {
		return '
<rdf:Description xmlns:fx="urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0#" rdf:about="">
<fx:DocumentType>INVOICE</fx:DocumentType>
<fx:DocumentFileName>factur-x.xml</fx:DocumentFileName>
<fx:Version>1.0</fx:Version>
<fx:ConformanceLevel>EN 16931</fx:ConformanceLevel>
</rdf:Description>
<rdf:Description xmlns:pdfaExtension="http://www.aiim.org/pdfa/ns/extension/" xmlns:pdfaSchema="http://www.aiim.org/pdfa/ns/schema#" xmlns:pdfaProperty="http://www.aiim.org/pdfa/ns/property#" rdf:about="">
<pdfaExtension:schemas>
<rdf:Bag>
<rdf:li rdf:parseType="Resource">
<pdfaSchema:schema>Factur-X PDFA Extension Schema</pdfaSchema:schema>
<pdfaSchema:namespaceURI>urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0#</pdfaSchema:namespaceURI>
<pdfaSchema:prefix>fx</pdfaSchema:prefix>
<pdfaSchema:property>
<rdf:Seq>
<rdf:li rdf:parseType="Resource"><pdfaProperty:name>DocumentFileName</pdfaProperty:name><pdfaProperty:valueType>Text</pdfaProperty:valueType><pdfaProperty:category>external</pdfaProperty:category><pdfaProperty:description>The name of the embedded XML document</pdfaProperty:description></rdf:li>
<rdf:li rdf:parseType="Resource"><pdfaProperty:name>DocumentType</pdfaProperty:name><pdfaProperty:valueType>Text</pdfaProperty:valueType><pdfaProperty:category>external</pdfaProperty:category><pdfaProperty:description>The type of the hybrid document in capital letters, e.g. INVOICE or ORDER</pdfaProperty:description></rdf:li>
<rdf:li rdf:parseType="Resource"><pdfaProperty:name>Version</pdfaProperty:name><pdfaProperty:valueType>Text</pdfaProperty:valueType><pdfaProperty:category>external</pdfaProperty:category><pdfaProperty:description>The actual version of the standard applying to the embedded XML document</pdfaProperty:description></rdf:li>
<rdf:li rdf:parseType="Resource"><pdfaProperty:name>ConformanceLevel</pdfaProperty:name><pdfaProperty:valueType>Text</pdfaProperty:valueType><pdfaProperty:category>external</pdfaProperty:category><pdfaProperty:description>The conformance level of the embedded XML document</pdfaProperty:description></rdf:li>
</rdf:Seq>
</pdfaSchema:property>
</rdf:li>
</rdf:Bag>
</pdfaExtension:schemas>
</rdf:Description>
';
	}

}
