import $ from 'cbj';
import server from 'configbox/server';

export default {

	initViewOnce: function() {
		console.log('View examples1 runs its initOnce method');
	},

	initViewEach: function() {
		console.log('View examples1 runs its initEach method');
	}

};
